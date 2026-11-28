import type {
    Account,
    AccountGroup,
    BillingCycle,
    CardTheme,
    CommitmentKind,
    Institution,
    PaymentMethod,
    TransactionSource,
} from '@/types/kira';
import {
    Car,
    Flag,
    Gift,
    GraduationCap,
    Heart,
    House,
    Landmark,
    Laptop,
    Moon,
    PiggyBank,
    Plane,
    Receipt,
    Repeat,
    Shield,
    ShoppingBag,
    Smartphone,
    Wallet,
    Zap,
} from 'lucide-vue-next';
import type { Component } from 'vue';

export const institutions: Record<Institution, { label: string; glow: string }> =
    {
        mae: { label: 'Maybank MAE', glow: '#FFCC00' },
        maybank: { label: 'Maybank', glow: '#FFCC00' },
        tng: { label: 'Touch ’n Go', glow: '#005ABE' },
        bank_islam: { label: 'Bank Islam', glow: '#B91C1C' },
        cimb: { label: 'CIMB', glow: '#DC2626' },
        public_bank: { label: 'Public Bank', glow: '#DC2626' },
        rhb: { label: 'RHB', glow: '#0284C7' },
        hlb: { label: 'Hong Leong', glow: '#1E3A8A' },
        gxbank: { label: 'GXBank', glow: '#6D28D9' },
        boost: { label: 'Boost', glow: '#E11D48' },
        grabpay: { label: 'GrabPay', glow: '#00B14F' },
        kwsp: { label: 'KWSP', glow: '#1D4ED8' },
        asb: { label: 'ASB', glow: '#2563EB' },
        tabung_haji: { label: 'Tabung Haji', glow: '#059669' },
        versa: { label: 'Versa', glow: '#0D9488' },
        sspn: { label: 'SSPN', glow: '#1D4ED8' },
        cash: { label: 'Cash', glow: '#10B981' },
        credit: { label: 'Credit Card', glow: '#64748B' },
        other: { label: 'Other', glow: '#64748B' },
    };

/** Institutions offered for each account group. "Other" doubles as "Other Savings". */
export const groupInstitutions: Record<AccountGroup, Institution[]> = {
    spending: [
        'mae',
        'tng',
        'bank_islam',
        'cimb',
        'public_bank',
        'rhb',
        'hlb',
        'gxbank',
        'boost',
        'grabpay',
        'other',
    ],
    savings: ['asb', 'kwsp', 'versa', 'tabung_haji', 'sspn', 'other'],
};

export const institutionOf = (
    account: Pick<Account, 'institution' | 'type'>,
): Institution => {
    if (account.institution) {
        return account.institution;
    }

    return account.type === 'cash' || account.type === 'credit'
        ? account.type
        : 'other';
};

export const cardThemes: Record<
    CardTheme,
    { label: string; base: string; sheen: string }
> = {
    obsidian: { label: 'Obsidian', base: '#0B0B0E', sheen: '#3F3F46' },
    rose_gold: { label: 'Rose Gold', base: '#2A171A', sheen: '#E8A598' },
    glacier: { label: 'Glacier', base: '#0E2230', sheen: '#9BD8F0' },
    midnight: { label: 'Midnight', base: '#0A1130', sheen: '#4F6BED' },
    emerald: { label: 'Emerald', base: '#05231A', sheen: '#34D399' },
};

export const cardBackground = (theme: CardTheme, glow: string): string => {
    const { base, sheen } = cardThemes[theme] ?? cardThemes.obsidian;

    return [
        `radial-gradient(110% 90% at 100% 0%, ${glow}8c 0%, transparent 58%)`,
        `radial-gradient(100% 90% at 0% 100%, ${sheen}59 0%, transparent 62%)`,
        base,
    ].join(', ');
};

export const commitmentKinds: Record<
    CommitmentKind,
    { label: string; group: 'bills' | 'debt'; icon: Component }
> = {
    utility_bill: { label: 'Utility Bill', group: 'bills', icon: Zap },
    rent_housing: { label: 'Rent / Housing', group: 'bills', icon: House },
    insurance_takaful: { label: 'Insurance / Takaful', group: 'bills', icon: Shield },
    subscription: { label: 'Subscription', group: 'bills', icon: Repeat },
    bnpl_instalment: { label: 'BNPL Instalment', group: 'debt', icon: ShoppingBag },
    bnpl_postpaid: { label: 'Postpaid BNPL', group: 'debt', icon: Receipt },
    loan_financing: { label: 'Loan / Financing', group: 'debt', icon: Landmark },
};

export const providers = [
    'TikTok PayLater',
    'SPayLater',
    'Atome',
    'Grab PayLater',
    'Boost PayFlex',
    'TNB',
    'Unifi',
    'PTPTN',
    'Maybank',
    'Other',
] as const;

export const billingCycles: Record<
    BillingCycle,
    { label: string; perMonth: number }
> = {
    weekly: { label: 'Weekly', perMonth: 52 / 12 },
    monthly: { label: 'Monthly', perMonth: 1 },
    quarterly: { label: 'Quarterly', perMonth: 1 / 3 },
    biannual: { label: 'Every 6 months', perMonth: 1 / 6 },
    yearly: { label: 'Yearly', perMonth: 1 / 12 },
};

export const paymentMethods: Record<PaymentMethod, string> = {
    qr: 'QR / DuitNow',
    transfer: 'Transfer',
    card: 'Card',
    cash: 'Cash',
    ewallet: 'E-Wallet',
    auto_debit: 'Auto debit',
};

export const sourceLabels: Record<TransactionSource, string> = {
    manual: 'Manual',
    csv_import: 'CSV',
    pdf_import: 'PDF',
    notification_parser: 'Auto',
};

export const goalIcons: Record<string, Component> = {
    flag: Flag,
    home: House,
    car: Car,
    plane: Plane,
    'graduation-cap': GraduationCap,
    heart: Heart,
    smartphone: Smartphone,
    laptop: Laptop,
    gift: Gift,
    'piggy-bank': PiggyBank,
    shield: Shield,
    moon: Moon,
};
