export type AccountType = 'bank' | 'ewallet' | 'cash' | 'credit';

export type Institution =
    | 'mae'
    | 'maybank'
    | 'tng'
    | 'bank_islam'
    | 'cimb'
    | 'public_bank'
    | 'rhb'
    | 'hlb'
    | 'gxbank'
    | 'boost'
    | 'grabpay'
    | 'kwsp'
    | 'asb'
    | 'tabung_haji'
    | 'versa'
    | 'sspn'
    | 'cash'
    | 'credit'
    | 'other';

export type AccountGroup = 'spending' | 'savings';

export type CardTheme =
    | 'obsidian'
    | 'midnight'
    | 'crimson'
    | 'emerald'
    | 'rose_gold'
    | 'glacier'
    | 'amethyst'
    | 'sunset_amber'
    | 'titanium'
    | 'forest'
    | 'ocean'
    | 'pure_carbon';

export interface Account {
    id: number;
    name: string;
    type: AccountType;
    institution: Institution | null;
    card_theme: CardTheme;
    color: string;
    balance_sen: number;
    credit_limit_sen: number | null;
    count_in_available_funds: boolean;
    account_group: AccountGroup;
    sort_order: number;
    transactions_count: number;
    incoming_transfers_count: number;
}

export interface Category {
    id: number;
    name: string;
    kind: 'expense' | 'income';
    bucket: 'needs' | 'wants' | 'savings';
    icon: string;
    sort_order: number;
}

export interface HealthPillar {
    key: 'cushion' | 'cashflow' | 'budgets' | 'debt' | 'punctuality';
    label: string;
    points: number;
    max: number;
    figures: Record<string, number | string | string[] | null>;
}

export interface HealthScore {
    score: number;
    rating: 'Strong' | 'Steady' | 'Needs Attention';
    has_history: boolean;
    pillars: HealthPillar[];
}

export type CommitmentKind =
    | 'utility_bill'
    | 'rent_housing'
    | 'insurance_takaful'
    | 'subscription'
    | 'bnpl_instalment'
    | 'bnpl_postpaid'
    | 'loan_financing';

export type BillingCycle =
    | 'weekly'
    | 'monthly'
    | 'quarterly'
    | 'biannual'
    | 'yearly';

export interface Commitment {
    id: number;
    title: string;
    kind: CommitmentKind;
    provider: string | null;
    billing_cycle: BillingCycle;
    amount_sen: number;
    due_day: number;
    total_installments: number | null;
    paid_installments: number;
    principal_total_sen: number | null;
    remaining_balance_sen: number | null;
    credit_limit_sen: number | null;
    first_payment_sen: number | null;
    auto_record: boolean;
    status: 'active' | 'paused' | 'completed';
    account_id: number | null;
    category_id: number | null;
    last_paid_date: string | null;
}

export type TransactionType = 'expense' | 'income' | 'transfer' | 'adjustment';

export type TransactionSource =
    | 'manual'
    | 'csv_import'
    | 'pdf_import'
    | 'notification_parser';

export type PaymentMethod =
    | 'qr'
    | 'transfer'
    | 'card'
    | 'cash'
    | 'ewallet'
    | 'auto_debit';

export interface TransactionItem {
    id: number;
    type: TransactionType;
    account_id: number;
    to_account_id: number | null;
    category_id: number | null;
    recurring_commitment_id: number | null;
    savings_goal_id: number | null;
    iou_id: number | null;
    /** Set on IOU transfers, which move a single account in or out. */
    iou_flow: 'in' | 'out' | null;
    /** Set on balance adjustments, which are neither income nor spending. */
    adjustment_flow: 'in' | 'out' | null;
    amount_sen: number;
    merchant_or_note: string;
    transacted_on: string;
    source: TransactionSource;
    payment_method: PaymentMethod;
    account: { id: number; name: string } | null;
    to_account: { id: number; name: string } | null;
    category: { id: number; name: string; icon: string } | null;
}

export interface BudgetItem {
    id: number;
    category_id: number | null;
    month: string;
    limit_sen: number;
}

export interface SavingsGoal {
    id: number;
    title: string;
    icon: string;
    target_sen: number;
    saved_sen: number;
    monthly_target_sen: number | null;
    deadline: string | null;
    status: 'active' | 'completed';
}

export interface Iou {
    id: number;
    direction: 'owed_to_me' | 'i_owe';
    person_name: string;
    note: string | null;
    amount_sen: number;
    account_id: number | null;
    occurred_on: string;
    due_on: string | null;
    is_settled: boolean;
    settled_on: string | null;
    settlement_account_id: number | null;
    account: { id: number; name: string; is_archived: boolean } | null;
    settlement_account: { id: number; name: string } | null;
    /** Ledger entries linked to this IOU; zero means no balance was ever moved. */
    transactions_count: number;
}

export interface ImportBatchItem {
    id: number;
    filename: string;
    source_type: string;
    imported_count: number;
    skipped_duplicates: number;
    created_at: string;
}

export type CaptureLogStatus = 'recorded' | 'duplicate' | 'unmatched' | 'promo_ignored' | 'needs_amount' | 'paired_transfer' | 'replaced_preauth' | 'approval_prompt';

/** What a captured alert already tells us about the payment it announces. */
export interface ExpensePrefill {
    accountId: number;
    paymentMethod: PaymentMethod;
    /** YYYY-MM-DD. */
    date: string;
    /** The captured alert to mark as recorded, when there is one. */
    logId: number | null;
}

export interface NotificationLogItem {
    id: number;
    package_name: string | null;
    raw_text: string;
    status: CaptureLogStatus;
    matched_account: string | null;
    amount_sen: number | null;
    transaction_id: number | null;
    /** The other party looks like the owner. */
    self_transfer: boolean;
    created_at: string;
}

export interface NativeDiagnostic {
    id: string;
    /** YYYY-MM-DD; empty on entries logged by an older version. */
    date: string;
    /** Local time on the phone, as HH:mm:ss. */
    time: string;
    package_name: string;
    title: string;
    text: string;
    /** "filtered_out", "group_summary", "dispatched_to_php" or "bridge_error: …". */
    stage: string;
}

export interface MonthStats {
    income_sen: number;
    expense_sen: number;
}

export type SortOrder = 'newest' | 'oldest' | 'largest' | 'smallest' | 'name';

export interface LedgerFilters {
    search: string;
    month: string | null;
    day: string | null;
    type: 'all' | TransactionType;
    minSen: number | null;
    maxSen: number | null;
    categoryId: number | null;
    accountId: number | null;
    source: 'all' | TransactionSource;
    sort: SortOrder;
}

export type PlanFilter = 'all' | 'spend' | 'save' | 'owe' | 'people';

export type TabId = 'home' | 'ledger' | 'plans' | 'tools';

export type SheetState =
    | { name: 'quick' }
    | { name: 'transaction'; type?: TransactionType; accountId?: number | null; prefill?: ExpensePrefill }
    | { name: 'parse'; prefill?: { raw_text: string; package: string | null } }
    | { name: 'csv' }
    | { name: 'payment' }
    | { name: 'detail'; transactionId: number }
    | { name: 'edit'; transactionId: number; type?: TransactionType }
    | { name: 'commitment'; commitmentId: number | null; group?: 'bills' | 'debt' }
    | { name: 'budget'; categoryId: number | null }
    | { name: 'goal' }
    | { name: 'goal-detail'; goalId: number }
    | {
          name: 'iou';
          prefill?: { amount_rm: string; account_id: number | null; note: string };
      }
    | { name: 'iou-settle'; iouId: number }
    | { name: 'accounts' }
    | {
          name: 'account';
          accountId: number | null;
          group?: AccountGroup;
          fromHome?: boolean;
      }
    | { name: 'capture' }
    | { name: 'backup' };
