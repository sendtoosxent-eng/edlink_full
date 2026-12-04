<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('designations')->orderBy('id')->each(function ($designation): void {
            $permissions = json_decode($designation->permissions ?: '[]', true) ?: [];

            if (! in_array('finance.adjustments', $permissions, true)) {
                return;
            }

            $permissions = array_values(array_filter($permissions, fn ($permission) => $permission !== 'finance.adjustments'));
            $permissions[] = 'finance.adjustments.request';
            $permissions[] = 'finance.adjustments.approve';

            DB::table('designations')->where('id', $designation->id)->update([
                'permissions' => json_encode(array_values(array_unique($permissions))),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        DB::table('designations')->orderBy('id')->each(function ($designation): void {
            $permissions = json_decode($designation->permissions ?: '[]', true) ?: [];
            $hasSplitPermission = in_array('finance.adjustments.request', $permissions, true)
                || in_array('finance.adjustments.approve', $permissions, true);

            if (! $hasSplitPermission) {
                return;
            }

            $permissions = array_values(array_filter($permissions, fn ($permission) => ! in_array($permission, ['finance.adjustments.request', 'finance.adjustments.approve'], true)));
            $permissions[] = 'finance.adjustments';

            DB::table('designations')->where('id', $designation->id)->update([
                'permissions' => json_encode(array_values(array_unique($permissions))),
                'updated_at' => now(),
            ]);
        });
    }
};
