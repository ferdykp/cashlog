<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CsvImportController;
use App\Http\Controllers\DebtController;
use App\Http\Controllers\EmailIntegrationController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\ExpenseRecapController;
use App\Http\Controllers\GoalCashAllocationController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\GoalFundingController;
use App\Http\Controllers\GoalItemController;
use App\Http\Controllers\GoalObligationController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\NetWorthController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SharedFinancialWorkspaceController;
use App\Http\Controllers\SplitBillController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransactionParseController;
use App\Http\Controllers\Webhooks\GmailPushWebhookController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use App\Http\Controllers\WhatsAppIntegrationController;
use App\Http\Controllers\WhatsAppVerificationController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/session/register', [AuthController::class, 'sessionRegister'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/session/login', [AuthController::class, 'sessionLogin'])->middleware('throttle:10,1');
Route::post('/forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:5,1');
Route::post('/reset-password', [PasswordController::class, 'reset'])->middleware('throttle:5,1');
Route::get('/auth/google/pending', [GoogleAuthController::class, 'pending'])->middleware('throttle:30,1');
Route::post('/auth/google/otp/resend', [GoogleAuthController::class, 'resend'])->middleware('throttle:3,1');
Route::post('/auth/google/otp/verify', [GoogleAuthController::class, 'verify'])->middleware('throttle:10,1');

// Route::get('/ping', fn() => response()->json(['message' => 'pong']))->middleware('auth:sanctum');
Route::post('/webhooks/whatsapp', WhatsAppWebhookController::class)->middleware('throttle:120,1');
Route::post('/webhooks/gmail', GmailPushWebhookController::class)->middleware('throttle:120,1');

Route::middleware('auth:sanctum')->group(function () {

    Route::get('/integrations/whatsapp', [WhatsAppIntegrationController::class, 'status']);
    Route::get('/integrations/email', [EmailIntegrationController::class, 'status']);
    Route::get('/integrations/email/imports', [EmailIntegrationController::class, 'imports']);
    Route::post('/integrations/email/{connection}/sync', [EmailIntegrationController::class, 'syncNow'])->middleware('throttle:3,1');
    Route::put('/integrations/email/{connection}/mappings', [EmailIntegrationController::class, 'saveMapping']);
    Route::put('/integrations/email/mappings/{mapping}', [EmailIntegrationController::class, 'updateMapping']);
    Route::delete('/integrations/email/mappings/{mapping}', [EmailIntegrationController::class, 'deleteMapping']);
    Route::put('/integrations/email/{connection}/ai', [EmailIntegrationController::class, 'updateAiPreference'])->middleware('throttle:10,1');
    Route::post('/integrations/email/imports/{import}/confirm', [EmailIntegrationController::class, 'confirm']);
    Route::post('/integrations/email/imports/{import}/reanalyze', [EmailIntegrationController::class, 'reanalyze'])->middleware('throttle:5,1');
    Route::post('/integrations/email/imports/{import}/ignore', [EmailIntegrationController::class, 'ignore']);
    Route::delete('/integrations/email/{connection}', [EmailIntegrationController::class, 'disconnect']);
    Route::post('/integrations/whatsapp/pairing', [WhatsAppIntegrationController::class, 'pairing'])->middleware('throttle:5,1');
    Route::delete('/integrations/whatsapp', [WhatsAppIntegrationController::class, 'disconnect']);
    Route::put('/integrations/whatsapp/preferences', [WhatsAppIntegrationController::class, 'preferences'])->middleware('throttle:20,1');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:6,1');
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/session/logout', [AuthController::class, 'sessionLogout']);
    Route::get('/user', fn (Request $request) => new UserResource($request->user()));
    Route::post('user/profile', [ProfileController::class, 'update']);
    Route::delete('user', AccountDeletionController::class)->middleware('throttle:5,1');
    Route::put('user/password', [PasswordController::class, 'change'])->middleware('throttle:5,1');
    Route::post('accounts/{account}/adjust-balance', [AccountController::class, 'adjustBalance']);
    Route::apiResource('accounts', AccountController::class);
    Route::apiResource('categories', CategoryController::class);
    Route::get('reports/expenses', ExpenseRecapController::class);
    Route::get('reports/dashboard-summary', [TransactionController::class, 'dashboardSummary']);
    Route::get('reports/monthly', [TransactionController::class, 'report']);
    Route::get('reports/cash-flow', [TransactionController::class, 'cashFlow']);
    Route::get('reports/net-worth', NetWorthController::class);
    Route::post('transactions/parse', TransactionParseController::class)->middleware('throttle:30,1');
    Route::get('transactions/export', [TransactionController::class, 'export']);
    Route::apiResource('transactions', TransactionController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::post('imports/scan', [ImportController::class, 'scan'])->middleware('throttle:20,1');
    Route::post('imports/csv/preview', [CsvImportController::class, 'preview'])->middleware('throttle:20,1');
    Route::post('imports/csv/commit', [CsvImportController::class, 'commit'])->middleware('throttle:10,1');
    Route::delete('imports/{transactionImport}/document', [ImportController::class, 'deleteSource']);
    Route::post('budgets/copy', [BudgetController::class, 'copy']);
    Route::apiResource('budgets', BudgetController::class)->only(['index', 'store', 'destroy']);
    Route::apiResource('bills', BillController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('bills/{bill}/paid', [BillController::class, 'markPaid']);
    Route::apiResource('debts', DebtController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('debts/{debt}/payments', [DebtController::class, 'pay']);
    Route::delete('debts/{debt}/payments/{payment}', [DebtController::class, 'destroyPayment']);
    Route::post('debts/{debt}/reminder', [DebtController::class, 'reminder']);
    Route::apiResource('split-bills', SplitBillController::class)->only(['index', 'store', 'destroy']);
    Route::post('split-bills/{splitBill}/share-text', [SplitBillController::class, 'shareText']);
    Route::get('goals/funding-summary', [GoalFundingController::class, 'all']);
    Route::apiResource('goals', GoalController::class);
    Route::get('goals/{goal}/contributions', [GoalController::class, 'contributions']);
    Route::post('goals/{goal}/contributions', [GoalController::class, 'addContribution']);
    Route::put('goals/{goal}/contributions/{contribution}', [GoalController::class, 'updateContribution']);
    Route::delete('goals/{goal}/contributions/{contribution}', [GoalController::class, 'deleteContribution']);
    Route::get('goals/{goal}/items', [GoalItemController::class, 'index']);
    Route::post('goals/{goal}/items', [GoalItemController::class, 'store']);
    Route::put('goals/{goal}/items/{item}', [GoalItemController::class, 'update']);
    Route::delete('goals/{goal}/items/{item}', [GoalItemController::class, 'destroy']);
    Route::get('goals/{goal}/items/{item}/obligations', [GoalObligationController::class, 'index']);
    Route::post('goals/{goal}/items/{item}/obligations', [GoalObligationController::class, 'store']);
    Route::put('goals/{goal}/items/{item}/obligations/{obligation}', [GoalObligationController::class, 'update']);
    Route::delete('goals/{goal}/items/{item}/obligations/{obligation}', [GoalObligationController::class, 'destroy']);
    Route::get('goals/{goal}/cash-allocations', [GoalCashAllocationController::class, 'index']);
    Route::post('goals/{goal}/cash-allocations', [GoalCashAllocationController::class, 'store']);
    Route::get('cash-allocations/accounts', [GoalCashAllocationController::class, 'accounts']);
    Route::get('goals/{goal}/funding', [GoalFundingController::class, 'summary']);
    Route::get('goals/{goal}/asset-allocations', [GoalFundingController::class, 'assets']);
    Route::post('goals/{goal}/assets/{asset}/allocations', [GoalFundingController::class, 'allocateAsset']);
    Route::get('assets/saving-consistency', [AssetController::class, 'savingConsistency']);
    Route::put('assets/saving-consistency/target', [AssetController::class, 'setMonthlyTarget']);
    Route::delete('assets/saving-consistency/target', [AssetController::class, 'deleteMonthlyTarget']);
    Route::put('assets/{asset}', [AssetController::class, 'update']);
    Route::apiResource('assets', AssetController::class)->only(['index', 'store', 'show', 'destroy']);
    Route::post('assets/{asset}/transactions', [AssetController::class, 'storeTransaction']);
    Route::post('assets/{asset}/complete-units', [AssetController::class, 'completeRdpuUnits']);
    Route::post('assets/{asset}/transactions/import', [AssetController::class, 'importHistory']);
    Route::post('assets/transactions/{transaction}/status', [AssetController::class, 'transition']);
    Route::post('assets/transactions/{transaction}/refunds', [AssetController::class, 'refund']);
    Route::post('assets/{asset}/prices', [AssetController::class, 'setPrice']);
    Route::post('assets/{asset}/auto-price', [AssetController::class, 'useAutoPrice']);
    Route::get('market-prices', [AssetController::class, 'marketPrices']);

    Route::get('shared-workspaces/invitations/pending', [SharedFinancialWorkspaceController::class, 'pendingInvitations']);
    Route::post('shared-workspaces/invitations/accept', [SharedFinancialWorkspaceController::class, 'acceptInvitation']);
    Route::post('shared-workspaces/invitations/{invitation}/accept', [SharedFinancialWorkspaceController::class, 'acceptPendingInvitation']);
    Route::get('shared-workspaces', [SharedFinancialWorkspaceController::class, 'index']);
    Route::post('shared-workspaces', [SharedFinancialWorkspaceController::class, 'store']);
    Route::put('shared-workspaces/{workspace}', [SharedFinancialWorkspaceController::class, 'update']);
    Route::delete('shared-workspaces/{workspace}', [SharedFinancialWorkspaceController::class, 'destroy']);
    Route::post('shared-workspaces/{workspace}/invitations', [SharedFinancialWorkspaceController::class, 'invite']);
    Route::delete('shared-workspaces/{workspace}/invitations/{invitation}', [SharedFinancialWorkspaceController::class, 'revokeInvitation']);
    Route::post('shared-workspaces/{workspace}/contributions', [SharedFinancialWorkspaceController::class, 'contribute']);
    Route::post('shared-workspaces/{workspace}/withdrawals', [SharedFinancialWorkspaceController::class, 'withdraw']);
    Route::post('shared-workspaces/{workspace}/assets', [SharedFinancialWorkspaceController::class, 'createAsset']);
    Route::put('shared-workspaces/{workspace}/assets/{asset}', [SharedFinancialWorkspaceController::class, 'updateAsset']);
    Route::delete('shared-workspaces/{workspace}/assets/{asset}', [SharedFinancialWorkspaceController::class, 'destroyAsset']);
    Route::post('shared-workspaces/{workspace}/goals', [SharedFinancialWorkspaceController::class, 'createGoal']);
    Route::put('shared-workspaces/{workspace}/goals/{goal}', [SharedFinancialWorkspaceController::class, 'updateGoal']);
    Route::delete('shared-workspaces/{workspace}/goals/{goal}', [SharedFinancialWorkspaceController::class, 'destroyGoal']);
    Route::post('shared-workspaces/{workspace}/goals/{goal}/allocations', [SharedFinancialWorkspaceController::class, 'allocateGoal']);
    Route::post('shared-workspaces/{workspace}/goals/{goal}/deposits', [SharedFinancialWorkspaceController::class, 'depositToGoal'])->middleware('throttle:30,1');
    Route::post('shared-workspaces/{workspace}/assets/{asset}/transactions', [SharedFinancialWorkspaceController::class, 'transactAsset']);
    Route::delete('shared-workspaces/{workspace}/members/{member}', [SharedFinancialWorkspaceController::class, 'removeMember']);
    Route::delete('shared-workspaces/{workspace}/membership', [SharedFinancialWorkspaceController::class, 'leave']);
    Route::get('shared-workspaces/{workspace}', [SharedFinancialWorkspaceController::class, 'show']);

    Route::post(
        '/integrations/whatsapp/otp/send',
        [WhatsAppVerificationController::class, 'send']
    )->middleware('throttle:5,60');

    Route::post(
        '/integrations/whatsapp/otp/verify',
        [WhatsAppVerificationController::class, 'verify']
    )->middleware('throttle:10,1');
});
