<?php

namespace App\Services;

use App\Models\AccountingJournal;
use App\Models\AccountingJournalLine;
use App\Models\AccountMapping;
use App\Models\LedgerAccount;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\StudentEnrolment;
use App\Models\StudentFeeAdjustment;
use App\Models\StudentFeeAssessment;
use App\Models\FeePayment;
use App\Models\FeePaymentAllocation;
use App\Models\Term;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentReceivablesService
{
    public function __construct(private readonly AccountingSetupService $setup, private readonly DoubleEntryService $journals) {}

    public function generateAssessments(School $school, Term $term, int $userId): array
    {
        abort_unless((int) $term->school_id === (int) $school->id, 404);
        $this->setup->activate($school, $userId);
        $receivable = $this->mapping($school->id, 'student_receivable');
        $defaultIncome = $this->mapping($school->id, 'default_fee_income');
        $created = 0;
        $existing = 0;
        StudentEnrolment::where('school_id', $school->id)->where('term_id', $term->id)->where('status', 'active')->where('base_fee_amount', '>', 0)
            ->orderBy('id')->chunkById(100, function ($enrolments) use ($school, $term, $userId, $receivable, $defaultIncome, &$created, &$existing) {
                foreach ($enrolments as $enrolment) {
                    DB::transaction(function () use ($enrolment, $school, $term, $userId, $receivable, $defaultIncome, &$created, &$existing) {
                        $key = 'enrolment:'.$enrolment->id.':tuition';
                        $assessment = StudentFeeAssessment::where('school_id', $school->id)->where('idempotency_key', $key)->lockForUpdate()->first();
                        if ($assessment) {
                            $existing++;

                            return;
                        }
                        $income = $enrolment->fee_structure_id
                            ? $this->optionalMapping($school->id, 'fee_structure:'.$enrolment->fee_structure_id) ?? $defaultIncome
                            : $defaultIncome;
                        $assessment = StudentFeeAssessment::create(['school_id' => $school->id, 'student_id' => $enrolment->student_id, 'term_id' => $term->id, 'fee_structure_id' => $enrolment->fee_structure_id, 'fee_item_code' => 'tuition', 'description' => 'Tuition fee assessment - '.$term->name, 'amount' => $enrolment->base_fee_amount, 'status' => 'draft', 'idempotency_key' => $key, 'created_by' => $userId]);
                        $journalDate = (int) $term->year === (int) now()->year ? now()->toDateString() : $term->year.'-01-01';
                        $this->setup->ensurePeriods($school, (int) $term->year);
                        $journal = $this->journals->create(['school_id' => $school->id, 'term_id' => $term->id, 'journal_date' => $journalDate, 'reference' => 'ASSESS-'.$assessment->id, 'description' => $assessment->description, 'journal_type' => 'fee_assessment', 'currency' => $this->currency($school->id), 'source_type' => StudentFeeAssessment::class, 'source_id' => $assessment->id, 'idempotency_key' => 'fee_assessment:'.$assessment->id], [
                            ['ledger_account_id' => $receivable->id, 'term_id' => $term->id, 'student_id' => $enrolment->student_id, 'description' => $assessment->description, 'debit' => $assessment->amount, 'credit' => 0],
                            ['ledger_account_id' => $income->id, 'term_id' => $term->id, 'student_id' => $enrolment->student_id, 'description' => $assessment->description, 'debit' => 0, 'credit' => $assessment->amount],
                        ], $userId);
                        $this->journals->submit($journal, $userId);
                        $assessment->update(['journal_id' => $journal->id, 'status' => 'submitted']);
                        $created++;
                    });
                }
            });

        return compact('created', 'existing');
    }

    public function postAdjustment(StudentFeeAdjustment $adjustment, int $reviewerId): AccountingJournal
    {
        $debitType = in_array($adjustment->type, ['scholarship', 'staff_child', 'waiver'], true) ? 'scholarship' : 'fee_discount';
        $debit = $this->mapping($adjustment->school_id, $debitType);
        $receivable = $this->mapping($adjustment->school_id, 'student_receivable');

        return $this->journals->createAndPost(['school_id' => $adjustment->school_id, 'term_id' => $adjustment->term_id, 'journal_date' => $adjustment->reviewed_at?->toDateString() ?? now()->toDateString(), 'reference' => 'ADJ-'.$adjustment->id, 'description' => ucfirst(str_replace('_', ' ', $adjustment->type)).': '.$adjustment->reason, 'journal_type' => 'fee_adjustment', 'currency' => $this->currency($adjustment->school_id), 'source_type' => StudentFeeAdjustment::class, 'source_id' => $adjustment->id, 'idempotency_key' => 'fee_adjustment:'.$adjustment->id], [
            ['ledger_account_id' => $debit->id, 'term_id' => $adjustment->term_id, 'student_id' => $adjustment->student_id, 'description' => $adjustment->reason, 'debit' => $adjustment->amount, 'credit' => 0],
            ['ledger_account_id' => $receivable->id, 'term_id' => $adjustment->term_id, 'student_id' => $adjustment->student_id, 'description' => 'Reduce student receivable', 'debit' => 0, 'credit' => $adjustment->amount],
        ], $adjustment->requested_by, $reviewerId, true);
    }

    public function applyAdvanceToAssessment(StudentFeeAssessment $assessment, int $userId): void
    {
        $advance = $this->mapping($assessment->school_id, 'fees_received_in_advance');
        $receivable = $this->mapping($assessment->school_id, 'student_receivable');
        $payments = FeePayment::posted()->where('school_id', $assessment->school_id)
            ->where('student_id', $assessment->student_id)->where('term_id', '<>', $assessment->term_id)
            ->orderBy('paid_at')->orderBy('id')->get();
        $remainingMinor = max(0, $this->receivableBalanceMinor($assessment->school_id, $assessment->student_id, $assessment->term_id, $receivable->id));

        foreach ($payments as $payment) {
            if ($remainingMinor <= 0) break;
            $receipt = AccountingJournal::where('school_id', $payment->school_id)->where('source_type', FeePayment::class)
                ->where('source_id', $payment->id)->where('journal_type', 'fee_receipt')->where('status', 'posted')->first();
            if (! $receipt) continue;
            $advanceMinor = (int) round((float) AccountingJournalLine::where('accounting_journal_id', $receipt->id)
                ->where('ledger_account_id', $advance->id)->where('credit', '>', 0)->sum('credit') * 100);
            $alreadyAllocatedMinor = (int) round((float) FeePaymentAllocation::where('fee_payment_id', $payment->id)
                ->where('term_id', '<>', $payment->term_id)->sum('amount') * 100);
            $applyMinor = min($remainingMinor, max(0, $advanceMinor - $alreadyAllocatedMinor));
            if ($applyMinor <= 0) continue;

            $this->journals->createAndPost([
                'school_id' => $assessment->school_id, 'term_id' => $assessment->term_id,
                'journal_date' => now()->toDateString(), 'reference' => 'ADV-'.$payment->id.'-'.$assessment->term_id,
                'description' => 'Apply advance fee payment to '.$assessment->description,
                'journal_type' => 'fee_advance_application', 'currency' => $this->currency($assessment->school_id),
                'idempotency_key' => 'fee_advance_application:'.$payment->id.':'.$assessment->term_id,
            ], [
                ['ledger_account_id' => $advance->id, 'term_id' => $payment->term_id, 'student_id' => $assessment->student_id, 'description' => 'Apply advance receipt', 'debit' => $this->money($applyMinor), 'credit' => 0],
                ['ledger_account_id' => $receivable->id, 'term_id' => $assessment->term_id, 'student_id' => $assessment->student_id, 'description' => 'Settle assessed future fee', 'debit' => 0, 'credit' => $this->money($applyMinor)],
            ], $payment->recorded_by ?: $userId, $userId, true);
            FeePaymentAllocation::create(['school_id' => $assessment->school_id, 'fee_payment_id' => $payment->id, 'student_id' => $assessment->student_id, 'term_id' => $assessment->term_id, 'amount' => $this->money($applyMinor)]);
            $remainingMinor -= $applyMinor;
        }
    }

    private function receivableBalanceMinor(int $schoolId, int $studentId, int $termId, int $accountId): int
    {
        $row = \App\Models\AccountingJournalLine::query()->join('accounting_journals as journals', 'journals.id', '=', 'accounting_journal_lines.accounting_journal_id')
            ->where('accounting_journal_lines.school_id', $schoolId)->where('journals.status', 'posted')
            ->where('accounting_journal_lines.ledger_account_id', $accountId)->where('accounting_journal_lines.student_id', $studentId)
            ->where('accounting_journal_lines.term_id', $termId)
            ->selectRaw('COALESCE(SUM(accounting_journal_lines.debit-accounting_journal_lines.credit),0) balance')->first();
        return (int) round((float) $row->balance * 100);
    }

    private function money(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }

    private function mapping(int $schoolId, string $type): LedgerAccount
    {
        $account = AccountMapping::with('account')->where('school_id', $schoolId)->where('mapping_type', $type)->whereNull('source_type')->whereNull('source_id')->first()?->account;
        if (! $account || ! $account->is_active || ! $account->accepts_postings || $account->currency !== $this->currency($schoolId)) {
            throw ValidationException::withMessages(['account_mapping' => "Configure the {$type} posting rule before continuing."]);
        }

        return $account;
    }

    private function currency(int $schoolId): string
    {
        return strtoupper((string) SchoolSetting::getValue($schoolId, 'accounting_currency', SchoolSetting::getValue($schoolId, 'currency', 'UGX')));
    }

    private function optionalMapping(int $schoolId, string $type): ?LedgerAccount
    {
        $account = AccountMapping::with('account')->where('school_id', $schoolId)->where('mapping_type', $type)->whereNull('source_type')->whereNull('source_id')->first()?->account;
        if ($account && $account->is_active && $account->accepts_postings && $account->account_class === 'income' && $account->currency === $this->currency($schoolId)) return $account;

        return null;
    }
}
