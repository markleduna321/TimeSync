<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ChangePasswordController;
use App\Http\Controllers\Api\AttendanceCorrectionController;
use App\Http\Controllers\Api\UserDocumentController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::redirect('/', '/login');

Route::get('/dashboard', function () {
    return Inertia::render('home-page/page');
})->middleware(['auth', 'password.changed'])->name('dashboard');

Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::get('/admin/company-documents', fn () => Inertia::render('admin/company-documents/page'))
        ->middleware('can:viewAny,App\Models\CompanyDocument')->name('admin.company-documents');
    Route::get('/document-tasks', fn () => Inertia::render('document-tasks/page'))->name('document-tasks');
    Route::get('/company-documents', fn () => Inertia::render('company-documents/page'))->name('company-documents');
    Route::get('/admin/users',         fn () => Inertia::render('admin/users/page'))->name('admin.users');
    Route::get('/admin/compensation',  fn () => Inertia::render('admin/compensation/page'))->name('admin.compensation');
    Route::get('/admin/organization',  fn () => Inertia::render('admin/organization/page'))->name('admin.organization');
    Route::get('/admin/holidays',      fn () => Inertia::render('admin/holidays/page'))->name('admin.holidays');
    Route::get('/admin/payroll',      fn () => Inertia::render('admin/payroll/page'))->name('admin.payroll');
    Route::get('/admin/reports',          fn () => Inertia::render('admin/reports/page'))->name('admin.reports');
    Route::get('/admin/leave-monetization', fn () => Inertia::render('admin/leave-monetization/page'))->name('admin.leave-monetization');
    Route::get('/admin/thirteenth-month',   fn () => Inertia::render('admin/thirteenth-month/page'))->name('admin.thirteenth-month');
    Route::get('/admin/documents',          fn () => Inertia::render('admin/documents/page'))->name('admin.documents');
    Route::get('/admin/tracker-settings',   fn () => Inertia::render('admin/tracker-settings/page'))
        ->middleware('can:viewAny,App\Models\TrackerSetting')->name('admin.tracker-settings');
    Route::get('/teams',            fn () => Inertia::render('teams/page'))->name('teams.index');
    Route::get('/time/my-time',     fn () => Inertia::render('time/my-time/page'))->name('time.my-time');
    Route::get('/time/timesheets',  fn () => Inertia::render('time/timesheets/page'))->name('time.timesheets');
    Route::get('/time/attendance',  fn () => Inertia::render('time/attendance/page'))->name('time.attendance');
    Route::get('/time/payslips',    fn () => Inertia::render('time/payslips/page'))->name('time.payslips');
    Route::get('/time/idle-reports', fn () => Inertia::render('time/idle-reports/page'))->name('time.idle-reports');
    // Proof download — web route so it streams through Laravel auth middleware
    Route::get('/attendance/corrections/{correction}/proof', [AttendanceCorrectionController::class, 'proof'])
        ->name('attendance.corrections.proof');
    Route::get('/documents/{document}/download', [UserDocumentController::class, 'download'])
        ->name('documents.download');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', fn () => inertia('profile/page'))->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/password/change',  [ChangePasswordController::class, 'show'])->name('password.change');
    Route::post('/password/change', [ChangePasswordController::class, 'update'])->name('password.change.update');
});

require __DIR__.'/auth.php';
