<?php

declare(strict_types=1);

use App\Allocations\IO\Http\Controllers\AllocationTypeController;
use App\Allocations\IO\Http\Controllers\CounterController;
use App\Allocations\IO\Http\Controllers\IssuedTicketController;
use App\Audit\IO\Http\Controllers\AuditLogController;
use App\Identity\IO\Http\Controllers\Auth\LoginController;
use App\Identity\IO\Http\Controllers\Auth\LogoutController;
use App\Identity\IO\Http\Controllers\Auth\OtpVerificationController;
use App\Identity\IO\Http\Controllers\Auth\RegistrationController;
use App\Identity\IO\Http\Controllers\CreateUserFromParticipantController;
use App\Identity\IO\Http\Controllers\HomeController;
use App\Identity\IO\Http\Controllers\ImpersonationController;
use App\Identity\IO\Http\Controllers\SwitchDutyController;
use App\Identity\IO\Http\Controllers\UserController;
use App\Identity\IO\Http\Controllers\UserRoleController;
use App\Operations\IO\Http\Controllers\ActivityController;
use App\Operations\IO\Http\Controllers\ActivityDocumentController;
use App\Operations\IO\Http\Controllers\ActivityExpenseController;
use App\Operations\IO\Http\Controllers\ActivityOrganiserController;
use App\Operations\IO\Http\Controllers\CreateActivityDocumentUploadUrlController;
use App\Operations\IO\Http\Controllers\DownloadActivityDocumentController;
use App\Operations\IO\Http\Controllers\StoreActivityReturnController;
use App\Operations\IO\Http\Controllers\ToggleActivityCompletionController;
use App\Participation\IO\Http\Controllers\BatchController;
use App\Participation\IO\Http\Controllers\CancelFundTransferController;
use App\Participation\IO\Http\Controllers\ConfirmFundTransferController;
use App\Participation\IO\Http\Controllers\CreateFundTransferReceiptUploadUrlController;
use App\Participation\IO\Http\Controllers\CreateParticipantImportUploadUrlController;
use App\Participation\IO\Http\Controllers\CreatePaymentSlipUploadUrlController;
use App\Participation\IO\Http\Controllers\DeactivateTicketController;
use App\Participation\IO\Http\Controllers\DeletePaymentController;
use App\Participation\IO\Http\Controllers\DeleteRelationController;
use App\Participation\IO\Http\Controllers\DownloadFundTransferReceiptController;
use App\Participation\IO\Http\Controllers\DownloadIssuedTicketController;
use App\Participation\IO\Http\Controllers\DownloadPaymentSlipController;
use App\Participation\IO\Http\Controllers\ExportParticipantRegisterController;
use App\Participation\IO\Http\Controllers\ExportParticipantsController;
use App\Participation\IO\Http\Controllers\IssueTicketController;
use App\Participation\IO\Http\Controllers\ParticipantController;
use App\Participation\IO\Http\Controllers\ParticipantImportController;
use App\Participation\IO\Http\Controllers\RecordPaymentController;
use App\Participation\IO\Http\Controllers\RejectFundTransferController;
use App\Participation\IO\Http\Controllers\ReportIndexController;
use App\Participation\IO\Http\Controllers\ResendTicketController;
use App\Participation\IO\Http\Controllers\ShowParticipantController;
use App\Participation\IO\Http\Controllers\StoreFundTransferController;
use App\Participation\IO\Http\Controllers\StoreMainFundTransferController;
use App\Participation\IO\Http\Controllers\StoreRelationController;
use App\Participation\IO\Http\Controllers\StreamPaymentSlipPreviewController;
use App\Participation\IO\Http\Controllers\TreasuryBatchController;
use App\Participation\IO\Http\Controllers\TreasuryOverviewController;
use App\Participation\IO\Http\Controllers\UpdateAttendanceController;
use App\Participation\IO\Http\Controllers\UpdatePaymentController;
use App\Participation\IO\Http\Controllers\UpdateRelationAttendanceController;
use App\Participation\IO\Http\Controllers\VerifyTicketController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:otp-request')
        ->name('login.store');

    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])
        ->middleware('throttle:otp-request')
        ->name('register.store');

    Route::get('/verify', [OtpVerificationController::class, 'show'])->name('verify');
    Route::post('/verify', [OtpVerificationController::class, 'store'])
        ->middleware('throttle:otp-verify')
        ->name('verify.store');
    Route::post('/verify/resend', [OtpVerificationController::class, 'resend'])
        ->middleware('throttle:otp-request')
        ->name('verify.resend');
});

Route::get('/tickets/{ticket}/verify', VerifyTicketController::class)
    ->middleware('signed')
    ->name('tickets.verify');

Route::middleware('auth')->group(function () {
    Route::get('/home', HomeController::class)->name('home');
    Route::post('/logout', LogoutController::class)->name('logout');
    Route::post('/duty', SwitchDutyController::class)->name('duty.switch');
    Route::post('/impersonation/stop', [ImpersonationController::class, 'destroy'])
        ->name('impersonation.stop');
});

Route::middleware(['auth', 'role:super_admin|main_treasurer|admin', 'duty.area:participants'])->group(function () {
    Route::get('/participants', ParticipantController::class)->name('participants.index');
    Route::get('/participants/export', ExportParticipantsController::class)->name('participants.export');
    Route::get('/participants/{participant}', ShowParticipantController::class)->name('participants.show');
    Route::post('/participants/{participant}/attendance', UpdateAttendanceController::class)->name('participants.attendance.update');
    Route::post('/participants/{participant}/relations', StoreRelationController::class)->name('participants.relations.store');
    Route::post('/participants/{participant}/relations/{relation}/attendance', UpdateRelationAttendanceController::class)->name('participants.relations.attendance.update');
    Route::delete('/participants/{participant}/relations/{relation}', DeleteRelationController::class)->name('participants.relations.destroy');
    Route::post('/participants/{participant}/payments', RecordPaymentController::class)->name('participants.payments.store');
    Route::post('/payments/slips/upload-url', CreatePaymentSlipUploadUrlController::class)->name('payments.slips.upload-url');
    Route::patch('/participants/{participant}/payments/{payment}', UpdatePaymentController::class)->name('participants.payments.update');
    Route::delete('/participants/{participant}/payments/{payment}', DeletePaymentController::class)->name('participants.payments.destroy');
    Route::post('/participants/{participant}/tickets', IssueTicketController::class)->name('participants.tickets.store');
    Route::post('/participants/{participant}/tickets/{ticket}/resend', ResendTicketController::class)->name('participants.tickets.resend');
    Route::patch('/participants/{participant}/tickets/{ticket}/deactivate', DeactivateTicketController::class)->name('participants.tickets.deactivate');
    Route::get('/participants/{participant}/payments/{payment}/slip', DownloadPaymentSlipController::class)->name('participants.payments.slip');
    Route::get('/participants/{participant}/payments/{payment}/slip/preview', StreamPaymentSlipPreviewController::class)->name('participants.payments.slip.preview');
    Route::get('/participants/{participant}/tickets/{ticket}/download', DownloadIssuedTicketController::class)->name('participants.tickets.download');
});

Route::middleware(['auth', 'role:super_admin|main_treasurer'])->group(function () {
    Route::get('/reports', ReportIndexController::class)->name('reports.index');
    Route::get('/reports/participant-register/export', ExportParticipantRegisterController::class)
        ->name('reports.participant-register.export');
});

Route::middleware(['auth', 'role:super_admin|main_treasurer|admin', 'duty.area:treasury'])->group(function () {
    Route::get('/treasury', TreasuryOverviewController::class)->name('treasury.index');
    Route::get('/treasury/batches/{batch}', TreasuryBatchController::class)->name('treasury.batches.show');
    Route::post('/treasury/receipts/upload-url', CreateFundTransferReceiptUploadUrlController::class)
        ->name('treasury.receipts.upload-url');
});

Route::middleware(['auth', 'duty.area:treasury'])->group(function () {
    Route::post('/treasury/batches/{batch}/fund-transfers', StoreFundTransferController::class)
        ->name('fund-transfers.store');
    Route::post('/treasury/fund-transfers', StoreMainFundTransferController::class)
        ->name('fund-transfers.main.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/fund-transfers/{fundTransfer}/confirm', ConfirmFundTransferController::class)
        ->name('fund-transfers.confirm');
    Route::post('/fund-transfers/{fundTransfer}/reject', RejectFundTransferController::class)
        ->name('fund-transfers.reject');
    Route::post('/fund-transfers/{fundTransfer}/cancel', CancelFundTransferController::class)
        ->name('fund-transfers.cancel');
    Route::get('/fund-transfers/{fundTransfer}/receipt', DownloadFundTransferReceiptController::class)
        ->name('fund-transfers.receipt');
});

Route::middleware(['auth', 'role:super_admin|main_treasurer', 'duty.area:allocations'])->prefix('allocations')->name('allocations.')->group(function () {
    Route::get('/types', [AllocationTypeController::class, 'index'])->name('types.index');
    Route::get('/types/create', [AllocationTypeController::class, 'create'])->name('types.create');
    Route::post('/types', [AllocationTypeController::class, 'store'])->name('types.store');
    Route::get('/types/{allocationType}/edit', [AllocationTypeController::class, 'edit'])->name('types.edit');
    Route::patch('/types/{allocationType}', [AllocationTypeController::class, 'update'])->name('types.update');
    Route::patch('/types/{allocationType}/toggle', [AllocationTypeController::class, 'toggle'])->name('types.toggle');
});

Route::middleware(['auth', 'role:super_admin|main_treasurer|admin', 'duty.area:tickets'])->prefix('allocations')->name('allocations.')->group(function () {
    Route::get('/tickets', [IssuedTicketController::class, 'index'])->name('tickets.index');
});

Route::middleware(['auth', 'role:super_admin|counter', 'duty.area:counter'])->prefix('allocations')->name('allocations.')->group(function () {
    Route::get('/counter', [CounterController::class, 'index'])->name('counter.index');
    Route::post('/counter', [CounterController::class, 'store'])->name('counter.store');
    Route::post('/counter/attendees/{participant}/email', [CounterController::class, 'storeEmail'])->name('counter.attendees.email');
    Route::post('/counter/attendees/{participant}/attendance', [CounterController::class, 'toggleAttendance'])->name('counter.attendees.attendance');
});

Route::middleware(['auth', 'duty.area:operations'])->prefix('operations')->name('operations.')->group(function () {
    Route::get('/', [ActivityController::class, 'index'])->name('activities.index');
    Route::get('/activities/create', [ActivityController::class, 'create'])->name('activities.create');
    Route::post('/activities', [ActivityController::class, 'store'])->name('activities.store');
    Route::get('/activities/{activity}', [ActivityController::class, 'show'])->name('activities.show');
    Route::patch('/activities/{activity}', [ActivityController::class, 'update'])->name('activities.update');
    Route::patch('/activities/{activity}/organisers', [ActivityOrganiserController::class, 'update'])->name('activities.organisers.update');
    Route::patch('/activities/{activity}/completion', ToggleActivityCompletionController::class)->name('activities.completion.toggle');
    Route::post('/activities/{activity}/returns', StoreActivityReturnController::class)->name('activities.returns.store');
    Route::post('/activities/{activity}/returns/upload-url', CreateFundTransferReceiptUploadUrlController::class)
        ->name('activities.returns.upload-url');

    Route::post('/activities/{activity}/expenses', [ActivityExpenseController::class, 'store'])->name('activities.expenses.store');
    Route::patch('/activities/{activity}/expenses/{expense}', [ActivityExpenseController::class, 'update'])->name('activities.expenses.update');
    Route::delete('/activities/{activity}/expenses/{expense}', [ActivityExpenseController::class, 'destroy'])->name('activities.expenses.destroy');

    Route::post('/activities/{activity}/documents', [ActivityDocumentController::class, 'store'])->name('activities.documents.store');
    Route::post('/activities/{activity}/documents/upload-url', CreateActivityDocumentUploadUrlController::class)
        ->name('activities.documents.upload-url');
    Route::delete('/activities/{activity}/documents/{document}', [ActivityDocumentController::class, 'destroy'])->name('activities.documents.destroy');
    Route::get('/activities/{activity}/documents/{document}/download', DownloadActivityDocumentController::class)->name('activities.documents.download');
});

Route::middleware(['auth', 'role:super_admin', 'duty.area:admin'])->group(function () {
    Route::get('/audit-log', AuditLogController::class)->name('audit.index');
    Route::resource('batches', BatchController::class)->except('show', 'destroy');
    Route::get('/users', UserController::class)->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::patch('/users/{user}/role', [UserRoleController::class, 'update'])->name('users.role.update');
    Route::post('/users/{user}/impersonate', [ImpersonationController::class, 'store'])
        ->name('users.impersonate');
    Route::post('/participants/import', [ParticipantImportController::class, 'store'])
        ->name('participants.import');
    Route::post('/participants/import/upload-url', CreateParticipantImportUploadUrlController::class)
        ->name('participants.import.upload-url');
    Route::post('/participants/{participant}/account', CreateUserFromParticipantController::class)
        ->name('participants.account.store');
});
