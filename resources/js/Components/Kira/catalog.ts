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

export const institutions: Record<Institution, { label: string }> =
    {
        mae: { label: 'Maybank MAE' },
        maybank: { label: 'Maybank' },
        tng: { label: 'Touch ’n Go' },
        bank_islam: { label: 'Bank Islam' },
        cimb: { label: 'CIMB' },
        public_bank: { label: 'Public Bank' },
        rhb: { label: 'RHB' },
        hlb: { label: 'Hong Leong' },
        gxbank: { label: 'GXBank' },
        boost: { label: 'Boost' },
        grabpay: { label: 'GrabPay' },
        kwsp: { label: 'KWSP' },
        asb: { label: 'ASB' },
        tabung_haji: { label: 'Tabung Haji' },
        versa: { label: 'Versa' },
        sspn: { label: 'SSPN' },
        cash: { label: 'Cash' },
        credit: { label: 'Credit Card' },
        other: { label: 'Other' },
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

interface CardThemeStyle {
    label: string;
    /** CSS background of the card face. */
    background: string;
    /** Light finishes take dark text. */
    light?: boolean;
}

const glow = (base: string, primary: string, secondary: string = primary) =>
    [
        `radial-gradient(110% 90% at 100% 0%, ${primary}8c 0%, transparent 58%)`,
        `radial-gradient(100% 90% at 0% 100%, ${secondary}40 0%, transparent 62%)`,
        base,
    ].join(', ');

export const cardThemes: Record<CardTheme, CardThemeStyle> = {
    obsidian: { label: 'Obsidian Gold', background: glow('#0B0B0E', '#F5B301') },
    midnight: { label: 'Midnight Cobalt', background: glow('#090D16', '#2F5BFF') },
    crimson: { label: 'Crimson Velvet', background: glow('#12090C', '#C8102E') },
    emerald: { label: 'Emerald Vault', background: glow('#081210', '#10B981', '#0D9488') },
    rose_gold: { label: 'Rose Gold', background: glow('#181114', '#F4A7B9', '#E8A598') },
    glacier: {
        label: 'Glacier Silver',
        background: 'linear-gradient(135deg, #FFFFFF 0%, #DDE3EA 38%, #F7F9FB 58%, #C3CCD6 100%)',
        light: true,
    },
    amethyst: { label: 'Royal Amethyst', background: glow('#110B1A', '#8B5CF6', '#A855F7') },
    sunset_amber: { label: 'Sunset Copper', background: glow('#160E09', '#F97316', '#C2672D') },
    titanium: {
        label: 'Natural Titanium',
        background: [
            'repeating-linear-gradient(100deg, rgba(255,255,255,0.16) 0 1px, transparent 1px 4px)',
            'linear-gradient(135deg, #D9D3CA 0%, #B7AFA4 42%, #CFC8BE 62%, #A9A196 100%)',
        ].join(', '),
        light: true,
    },
    forest: { label: 'Deep Forest', background: glow('#062118', '#86E3B0', '#D4B24C') },
    ocean: { label: 'Pacific Teal', background: glow('#071E2B', '#22D3EE', '#2563EB') },
    pure_carbon: {
        label: 'Stealth Carbon',
        background: [
            'repeating-linear-gradient(45deg, rgba(255,255,255,0.035) 0 2px, transparent 2px 5px)',
            'repeating-linear-gradient(-45deg, rgba(255,255,255,0.025) 0 2px, transparent 2px 5px)',
            '#09090B',
        ].join(', '),
    },
};

/**
 * Background and text colours of a card. Children use the variables, so light finishes
 * stay readable.
 */
export const cardStyle = (theme: CardTheme): Record<string, string> => {
    const { background, light } = cardThemes[theme] ?? cardThemes.obsidian;

    return {
        background,
        color: light ? '#09090B' : '#FFFFFF',
        '--card-fg': light ? '#09090B' : '#FFFFFF',
        '--card-on-fg': light ? '#FFFFFF' : '#09090B',
        '--card-muted': light ? '#27272A' : '#CBD5E1',
        '--card-chip': light ? 'rgba(9,9,11,0.09)' : 'rgba(255,255,255,0.11)',
        '--card-error': light ? '#991B1B' : '#FCA5A5',
    };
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

/** Kept in step with MalaysianNotificationParserService::sourceForPackage(). */
const appNames: Array<[RegExp, string]> = [
    [/samsung\.android\.spay/, 'Samsung Wallet'],
    [/bankislam|bimb/, 'Bank Islam'],
    [/gxbank/, 'GXBank'],
    [/tngdigital/, 'Touch ’n Go'],
    [/pbebank|publicbank/, 'Public Bank'],
    [/rhb/, 'RHB'],
    [/hongleong|(^|[._])hlb/, 'Hong Leong'],
    [/cimb/, 'CIMB'],
    [/myboost/, 'Boost'],
    [/grabtaxi/, 'Grab'],
    [/maybank|(^|[._])m2u|(^|[._])mae([._]|$)/, 'Maybank'],
    [/ambank/, 'AmBank'],
    [/alliancebank/, 'Alliance'],
    [/rytbank/, 'Ryt Bank'],
];

/** A short badge for the app that sent an alert. */
export const appLabel = (packageName: string | null): string =>
    packageName === null
        ? 'Unknown app'
        : (appNames.find(([pattern]) => pattern.test(packageName.toLowerCase()))?.[1] ?? packageName);
