<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Settings Routes
|--------------------------------------------------------------------------
|
| BORDERSALES CRM settings routes are defined in routes/web.php.
| The default Laravel starter-kit settings routes have been removed
| to prevent conflicts with the CRM settings pages.
|
*/

// Route::middleware(['auth'])->group(function () {
//     Route::redirect('settings', 'settings/profile');

//     Route::livewire('settings/profile', 'pages::settings.profile')->name('profile.edit');
// });

// Route::middleware(['auth', 'verified'])->group(function () {
//     Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');

//     Route::livewire('settings/security', 'pages::settings.security')
//         ->middleware([
//             'password.confirm',
//         ])
//         ->name('security.edit');
// });

// Route::get('.well-known/passkey-endpoints', function () {
//     return response()->json([
//         'enroll' => route('security.edit'),
//         'manage' => route('security.edit'),
//     ]);
// })->name('well-known.passkeys');
