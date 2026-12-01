<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

Artisan::command('admin:create {username}', function () {
    $username = $this->argument('username');
    $password = $this->secret('Admin password');
    $input = Validator::make(compact('username', 'password'), [
        'username' => 'required|string|max:100|regex:/^[a-zA-Z0-9_.-]+$/|unique:users',
        'password' => 'required|string|min:8|max:72',
    ]);
    if ($input->fails()) {
        $this->error($input->errors()->first());
        return 1;
    }
    $user = new User();
    $user->forceFill([
        'username' => $username, 'name' => $username, 'email' => $username.'@local.invalid',
        'password' => Hash::make($password),
    ])->save();
    $this->info('Administrator created.');
    return 0;
});

