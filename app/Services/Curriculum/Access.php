<?php

namespace App\Services\Curriculum;

use App\Models\Curriculum\Assessment;
use App\Models\Curriculum\Binding;
use App\Models\Student;
use App\Models\User;
use App\Support\ChatAccess;
use App\Support\TeacherAcademicScope;
use Illuminate\Database\Eloquent\Model;

class Access
{
    public static function actor(): User
    {
        return ChatAccess::actor();
    }

    public static function school(Model $record): User
    {
        $user = self::actor();
        self::requireSecondarySchool($user);
        abort_unless((int) $record->school_id === (int) $user->school_id, 404);

        return $user;
    }

    public static function allows(User $user, string $right): bool
    {
        if ($user->school?->school_type !== 'secondary') {
            return false;
        }

        if (in_array($user->role, ['student', 'parent'], true)) {
            return false;
        }

        return $user->hasPermission('curriculum.'.$right) || match ($right) {
            'manage', 'official' => $user->hasPermission('settings.manage'),
            'assess' => $user->hasPermission('exams.marks') || $user->hasPermission('exams.setup'),
            'approve', 'publish' => $user->hasPermission('exams.setup') && $user->hasPermission('exams.results'),
            'view' => $user->hasPermission('exams.results') || $user->hasPermission('exams.marks'),
            default => false,
        };
    }

    public static function requireRight(string $right): User
    {
        $user = self::actor();
        abort_unless(self::allows($user, $right), 403);

        return $user;
    }

    public static function requireSecondarySchool(User $user): void
    {
        abort_unless($user->school?->school_type === 'secondary', 404);
    }

    public static function assessment(Assessment $assessment, string $right = 'view'): User
    {
        $user = self::school($assessment);
        abort_unless(self::allows($user, $right), 403);
        if (TeacherAcademicScope::isTeacher($user) && ! self::allows($user, 'manage')) {
            abort_unless($assessment->subject_id
                ? TeacherAcademicScope::canEnterPaper($user, $assessment->school_class_id, $assessment->subject_id, $assessment->term_id)
                : TeacherAcademicScope::classIds($user)->contains($assessment->school_class_id), 403);
        }

        return $user;
    }

    public static function reportBinding(Binding $binding): User
    {
        $user = self::school($binding);
        abort_unless(self::allows($user, 'approve') || self::allows($user, 'manage'), 403);
        if (TeacherAcademicScope::isTeacher($user) && ! self::allows($user, 'manage')) {
            abort_unless(TeacherAcademicScope::classIds($user)->contains($binding->school_class_id), 403);
        }

        return $user;
    }

    public static function learner(Student $student, int $termId): User
    {
        $user = self::school($student);
        if (in_array($user->role, ['student', 'parent'], true)) {
            abort_unless($user->portalStudents()->where('students.school_id', $user->school_id)->whereKey($student->id)->exists(), 404);
        } else {
            abort_unless(self::allows($user, 'view') || self::allows($user, 'manage'), 403);
            if (TeacherAcademicScope::isTeacher($user) && ! self::allows($user, 'manage')) {
                abort_unless(TeacherAcademicScope::scopeStudents(Student::query(), $user, $termId)->whereKey($student->id)->exists(), 404);
            }
        }

        return $user;
    }
}
