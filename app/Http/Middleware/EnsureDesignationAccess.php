<?php

namespace App\Http\Middleware;

use App\Support\TeacherAcademicScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDesignationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route()?->getName() ?? '';
        if ($route === 'students.profile' && $request->user() && TeacherAcademicScope::isTeacher($request->user())) {
            // The profile controller enforces the teacher's assigned learner scope.
            return $next($request);
        }
        if ($route === 'reports.student-term-report.show'
            && in_array($request->user()?->role, ['parent', 'student'], true)) {
            // The report component checks the learner link and published marks.
            return $next($request);
        }
        $permission = match ($route) {
            'students.index', 'graduates.index', 'graduates.certificate', 'graduates.recommendation' => 'students.view',
            'students.register', 'student-categories.index', 'students.portal-access', 'students.profile.status' => 'students.manage',
            'students.activities', 'students.activities.export' => null,
            'fee-payments.index' => null,
            'fee-adjustments.index' => 'finance.adjustments.approve',
            'terms.index', 'fee-structures.index' => 'finance.ledger',
            'expenses.index' => 'finance.expenses',
            'finance.ledger' => null,
            'finance.ledger.approve', 'finance.ledger.reject', 'finance.ledger.reverse', 'finance.accounts.store',
            'finance.transfers.store', 'finance.transfers.approve' => 'finance.ledger',
            'accounting.index' => 'accounting.dashboard.view', 'accounting.exports' => 'accounting.reports.export', 'accounting.assets' => 'accounting.assets.view',
            'accounting.reconciliations', 'accounting.reconciliations.store', 'accounting.reconciliations.reopen' => 'accounting.reconciliations.manage',
            'accounting.fee-adjustments.review' => 'finance.adjustments.approve',
            'attendance.index' => 'attendance.daily',
            'attendance.subject' => 'attendance.subject',
            'attendance.reports' => 'attendance.reports',
            'classes.index' => 'academics.classes',
            'subjects.index', 'subject-selections.index' => 'academics.subjects',
            'timetable.index' => 'academics.timetable',
            'events.index' => 'academics.events',
            'promotions.index' => 'academics.promotions',
            'exams.setup' => 'exams.setup',
            'exams.marks' => 'exams.marks',
            'exams.results' => 'exams.results',
            'grading-scales.index' => 'exams.setup',
            'staff.index' => 'staff.directory',
            'staff.register' => 'staff.manage',
            'staff.attendance' => 'staff.attendance',
            'payroll.index' => 'staff.payroll',
            'designations.index' => 'staff.designations',
            'parents.index', 'parents.register' => 'parents.manage',
            'communications.index', 'communications.whatsapp' => 'parents.communications',
            'reports.index', 'reports.exports.download', 'reports.student-term-report',
            'reports.student-term-report.show', 'reports.bulk-term-reports' => 'reports.view',
            'reports.settings' => 'settings.manage',
            'settings.audit-trail', 'privacy.requests', 'privacy.requests.store',
            'privacy.requests.execute', 'settings.index', 'settings.result-access', 'settings.whatsapp' => 'settings.manage',
            'students.id-cards', 'students.id-cards.generate' => 'students.view',
            default => null,
        };

        $module = match (true) {
            in_array($route, ['students.activities', 'students.activities.export'], true) => null,
            str_starts_with($route, 'students.'), str_starts_with($route, 'graduates.'), str_starts_with($route, 'student-categories.') => 'students',
            str_starts_with($route, 'fee-'), str_starts_with($route, 'terms.'), str_starts_with($route, 'expenses.') => 'finance',
            str_starts_with($route, 'accounting.') => 'accounting',
            str_starts_with($route, 'attendance.') => 'attendance',
            str_starts_with($route, 'classes.'), str_starts_with($route, 'subjects.'), str_starts_with($route, 'subject-selections.'), str_starts_with($route, 'grading-scales.'), str_starts_with($route, 'timetable.'), str_starts_with($route, 'events.'), str_starts_with($route, 'promotions.') => 'academics',
            $route === 'workbench.home' => null,
            $route === 'leaves.index' => null,
            str_starts_with($route, 'staff.'), str_starts_with($route, 'payroll.'), str_starts_with($route, 'leaves.'), str_starts_with($route, 'designations.') => 'staff',
            str_starts_with($route, 'exams.'), str_starts_with($route, 'my-results') => 'exams',
            str_starts_with($route, 'parents.'), str_starts_with($route, 'communications.') => 'parents',
            str_starts_with($route, 'reports.') => 'reports',
            str_starts_with($route, 'settings.') => 'settings',
            default => null,
        };

        $user = $request->user();
        if ($route === 'fee-payments.index') {
            abort_unless(
                $user?->hasPermission('finance.payments') || $user?->hasPermission('finance.adjustments.request'),
                403
            );

            return $next($request);
        }

        if ($route === 'students.index' && $user && TeacherAcademicScope::isTeacher($user)) {
            abort_unless(TeacherAcademicScope::canViewStudentDirectory($user), 403);

            return $next($request);
        }
        if ($route === 'exams.marks') {
            abort_unless($user?->hasPermission('exams.marks') || $user?->hasPermission('exams.results'), 403);

            return $next($request);
        }
        if ($route === 'settings.exam-categories') {
            abort_unless($user?->hasPermission('settings.manage') || $user?->hasPermission('exams.setup'), 403);

            return $next($request);
        }
        abort_unless(! $permission || $user?->hasPermission($permission), 403);
        abort_unless($permission || ! $module || $user?->hasModuleAccess($module), 403);

        return $next($request);
    }
}
