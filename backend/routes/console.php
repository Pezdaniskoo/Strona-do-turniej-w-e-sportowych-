<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

if (app()->isProduction()) {
    Artisan::command('arena:activity', function () {
        $rows = DB::table('activity_logs')->latest('id')->limit(50)->get(['created_at', 'user_id', 'action']);
        $this->table(['UTC', 'User', 'Action'], $rows->map(fn ($row) => (array) $row));
    })->purpose('Show the last 50 actions');

    Artisan::command('arena:block {type} {id} {--restore}', function (string $type, string $id) {
        $table = ['user' => 'users', 'team' => 'teams'][$type] ?? null;
        if (! $table || ! preg_match('/^[1-9][0-9]{0,17}$/D', $id)) {
            $this->error('Provide user or team and a positive ID.');

            return 1;
        }

        $block = ! $this->option('restore');
        $action = ($block ? 'Block' : 'Restore')." $type #$id";
        $found = DB::transaction(function () use ($table, $id, $block, $action) {
            if (! DB::table($table)->where('id', $id)->update(['is_blocked' => $block, 'updated_at' => now()])) {
                return false;
            }
            DB::table('activity_logs')->insert(['action' => $action, 'updates_catalog' => true, 'created_at' => now()]);

            return true;
        });
        if (! $found) {
            $this->error('ID not found.');

            return 1;
        }
        $this->info($action);
    })->purpose('Block or restore a user or team by ID');

    return;
}

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('arena:admin {email}', function () {
    $user = User::where('email', mb_strtolower(trim($this->argument('email'))))->first();
    if (! $user) {
        $this->error(__('community.user_missing'));

        return 1;
    }

    $user->is_admin = true;
    $user->save();
    $this->info(__('community.admin_granted', ['name' => $user->name]));
})->purpose('Grant administrator access to an existing Arena account');
