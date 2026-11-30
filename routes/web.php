<?php

use App\Http\Controllers\KiraController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [KiraController::class, 'index'])->name('kira.index');
Route::post('/transactions', [KiraController::class, 'storeTransaction'])->name('kira.transactions.store');
Route::put('/self-transfer-keywords', [KiraController::class, 'saveSelfTransferKeywords'])->name('kira.self-transfer-keywords.update');
Route::patch('/transactions/{transaction}', [KiraController::class, 'updateTransaction'])->name('kira.transactions.update');
Route::delete('/transactions/{transaction}', [KiraController::class, 'destroyTransaction'])->name('kira.transactions.destroy');
Route::post('/accounts', [KiraController::class, 'storeAccount'])->name('kira.accounts.store');
Route::post('/accounts/reorder', [KiraController::class, 'reorderAccounts'])->name('kira.accounts.reorder');
Route::patch('/accounts/{account}', [KiraController::class, 'updateAccount'])->name('kira.accounts.update');
Route::delete('/accounts/{account}', [KiraController::class, 'destroyAccount'])->name('kira.accounts.destroy');
Route::post('/accounts/{account}/adjust', [KiraController::class, 'adjustAccount'])->name('kira.accounts.adjust');
Route::post('/parse-notification', [KiraController::class, 'parseNotification'])->name('kira.parse');
Route::post('/native/notification-capture', [KiraController::class, 'captureNotification'])->name('kira.native.capture');
Route::post('/import-csv', [KiraController::class, 'importCsv'])->name('kira.import.csv');
Route::post('/commitments', [KiraController::class, 'storeCommitment'])->name('kira.commitments.store');
Route::post('/commitments/{commitment}/pay', [KiraController::class, 'payCommitment'])->name('kira.commitments.pay');
Route::patch('/commitments/{commitment}/toggle', [KiraController::class, 'toggleCommitment'])->name('kira.commitments.toggle');
Route::patch('/commitments/{commitment}', [KiraController::class, 'updateCommitment'])->name('kira.commitments.update');
Route::delete('/commitments/{commitment}', [KiraController::class, 'destroyCommitment'])->name('kira.commitments.destroy');
Route::post('/budgets', [KiraController::class, 'storeBudget'])->name('kira.budgets.store');
Route::delete('/budgets/{budget}', [KiraController::class, 'destroyBudget'])->name('kira.budgets.destroy');
Route::post('/goals', [KiraController::class, 'storeGoal'])->name('kira.goals.store');
Route::post('/goals/{goal}/contribute', [KiraController::class, 'contributeGoal'])->name('kira.goals.contribute');
Route::delete('/goals/{goal}', [KiraController::class, 'destroyGoal'])->name('kira.goals.destroy');
Route::post('/ious', [KiraController::class, 'storeIou'])->name('kira.ious.store');
Route::patch('/ious/{iou}/settle', [KiraController::class, 'settleIou'])->name('kira.ious.settle');
Route::delete('/ious/{iou}', [KiraController::class, 'destroyIou'])->name('kira.ious.destroy');
Route::get('/backup/json', [KiraController::class, 'downloadJsonBackup'])->name('kira.backup.json');
Route::post('/restore/json', [KiraController::class, 'restoreJsonBackup'])->name('kira.restore.json');
Route::get('/backup/sqlite', [KiraController::class, 'downloadBackup'])->name('kira.backup');

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
