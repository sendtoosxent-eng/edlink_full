<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id', 'school_class_id', 'stream_id', 'student_category_id', 'term_id', 'status',
        'name', 'admission_no', 'lin',
        'date_of_birth', 'gender', 'admission_date', 'photo_path',
        'nationality', 'religion', 'blood_group', 'home_address', 'medical_notes',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'admission_date' => 'date',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(StudentCategory::class, 'student_category_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function guardians(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }

    /** A permanent record of each term's placement and mapped fee. */
    public function enrolments(): HasMany
    {
        return $this->hasMany(StudentEnrolment::class);
    }

    public function placementFor(?Term $term): ?StudentEnrolment
    {
        if (! $term) {
            return null;
        }

        return $this->enrolments()
            ->with(['schoolClass', 'stream', 'category'])
            ->where('term_id', $term->id)
            ->first();
    }

    public function displaySchoolClass(?Term $term = null): ?SchoolClass
    {
        return $this->placementFor($term)?->schoolClass ?? $this->schoolClass;
    }

    public function displayStream(?Term $term = null): ?Stream
    {
        return $this->placementFor($term)?->stream ?? $this->stream;
    }

    public function subjectSelections(): HasMany
    {
        return $this->hasMany(StudentSubjectSelection::class);
    }

    public function graduationRecords(): HasMany
    {
        return $this->hasMany(GraduationRecord::class);
    }

    public function activeGraduation(): HasOne
    {
        return $this->hasOne(GraduationRecord::class)
            ->whereNull('reversed_at')
            ->latestOfMany('graduated_at');
    }

    public function feePayments(): HasMany
    {
        return $this->hasMany(FeePayment::class);
    }

    public function feeAdjustments(): HasMany
    {
        return $this->hasMany(StudentFeeAdjustment::class);
    }

    public function postedFeePayments(): HasMany
    {
        return $this->hasMany(FeePayment::class)->whereExists(function ($query) {
            $query->selectRaw('1')->from('finance_ledger_entries')
                ->whereColumn('finance_ledger_entries.source_id', 'fee_payments.id')
                ->where('finance_ledger_entries.source_type', FeePayment::class)
                ->where('finance_ledger_entries.status', 'posted');
        });
    }

    public function arrears(): HasMany
    {
        return $this->hasMany(Arrears::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path && Storage::disk('public')->exists($this->photo_path)
            ? URL::signedRoute('profile-photo.show', ['type' => 'student', 'person' => $this->id, 'v' => substr(sha1($this->photo_path), 0, 12)])
            : null;
    }

    /**
     * The base fee for this student's class + category, in a given term
     * (defaults to the school's current term).
     */
    public function mappedFeeAmount(?Term $term = null): ?float
    {
        $term ??= $this->school->currentTerm();

        if (! $term) {
            return null;
        }

        // Enrolments are the accounting record. Their fee is a snapshot taken
        // when the learner joined the term, so later edits to fee structures
        // cannot alter an already-opened or closed term.
        $enrolment = $this->relationLoaded('enrolments')
            ? $this->enrolments->firstWhere('term_id', $term->id)
            : $this->enrolments()->where('term_id', $term->id)->first();

        if ($enrolment) {
            return (float) $enrolment->base_fee_amount;
        }

        if (! $this->schoolClass || ! $this->category) {
            return null;
        }

        return FeeStructure::amountFor($this->schoolClass, $this->category, $term);
    }

    /**
     * Any arrears applied to the given term (defaults to current).
     */
    public function arrearsDueIn(?Term $term = null): float
    {
        if (! $this->isActive()) {
            return 0;
        }

        $term ??= $this->school->currentTerm();

        if (! $term) {
            return 0;
        }

        return (float) ($this->relationLoaded('arrears')
            ? $this->arrears->where('applied_term_id', $term->id)->sum('amount')
            : $this->arrears()->where('applied_term_id', $term->id)->sum('amount'));
    }

    /**
     * Total amount owed this term: base fee + any arrears applied to it.
     */
    public function totalDue(?Term $term = null): float
    {
        if (! $this->isActive()) {
            return 0;
        }

        $term ??= $this->school->currentTerm();

        return $this->adjustedFeeAmount($term) + $this->arrearsDueIn($term);
    }

    public function feeAdjustmentTotal(?Term $term = null): float
    {
        $term ??= $this->school->currentTerm();
        if (! $term) {
            return 0;
        }

        // SQL aggregation keeps decimal values numeric on every database driver.
        return (float) $this->feeAdjustments()->where('term_id', $term->id)->where('status', 'approved')->sum('amount');
    }

    public function adjustedFeeAmount(?Term $term = null): float
    {
        $baseFee = (float) ($this->mappedFeeAmount($term) ?? 0);

        return max(0, $baseFee - $this->feeAdjustmentTotal($term));
    }

    public function totalPaid(?Term $term = null): float
    {
        $term ??= $this->school->currentTerm();

        if (! $term) {
            return 0;
        }

        $direct = (float) $this->postedFeePayments()->where('term_id', $term->id)
            ->whereDoesntHave('allocations')->sum('amount');
        $allocated = (float) FeePaymentAllocation::query()->where('school_id', $this->school_id)
            ->where('student_id', $this->id)->where('term_id', $term->id)
            ->whereHas('payment', fn ($query) => $query->whereHas('ledgerEntry', fn ($ledger) => $ledger->where('status', 'posted')))
            ->sum('amount');

        return $direct + $allocated;
    }

    public function balance(?Term $term = null): float
    {
        if (! $this->isActive()) {
            return 0;
        }

        return $this->totalDue($term) - $this->totalPaid($term);
    }
}
