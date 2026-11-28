import type { HealthPillar } from '@/types/kira';
import { formatRM } from './format';

export interface PillarCopy {
    detail: string;
    tip: string;
}

/** Plain-English wording for a pillar. Amounts follow the privacy toggle. */
export const describePillar = (pillar: HealthPillar): PillarCopy => {
    const number = (key: string) => Number(pillar.figures[key] ?? 0);
    const full = pillar.points === pillar.max;

    if (pillar.key === 'cushion') {
        const savings = number('savings_sen');
        const average = number('average_expense_sen');

        if (!average) {
            return {
                detail: `${formatRM(savings)} saved. No spending recorded yet to compare it with.`,
                tip: 'Record your expenses so your cushion can be measured in months.',
            };
        }

        return {
            detail: `${formatRM(savings)} saved covers ${(savings / average).toFixed(1)} months of spending at ${formatRM(average)} a month.`,
            tip: full
                ? 'You have at least three months set aside.'
                : `Add ${formatRM(Math.max(0, average * 3 - savings))} to savings to reach three months.`,
        };
    }

    if (pillar.key === 'cashflow') {
        if (pillar.figures.basis === 'none') {
            return {
                detail: 'No income recorded yet, so this pillar sits at half.',
                tip: 'Record your salary or other income.',
            };
        }

        const rate = number('rate_percent');

        return {
            detail: `${pillar.figures.basis === 'previous' ? 'No income yet this month. Last income month' : 'This month'}: you kept ${rate}% of ${formatRM(number('income_sen'))}.`,
            tip: full
                ? 'You are keeping at least 20% of your income.'
                : rate < 0
                  ? 'Spending is above income. Cut back before adding new commitments.'
                  : 'Aim to keep at least 20% of your income.',
        };
    }

    if (pillar.key === 'budgets') {
        const total = number('total');

        if (!total) {
            return {
                detail: 'No budgets this month, so this pillar sits at half.',
                tip: 'Set an All spending budget to start.',
            };
        }

        return {
            detail: `${number('within')} of ${total} budgets are within their limit.`,
            tip: full ? 'Every budget is on track.' : 'Review the budgets that are over their limit.',
        };
    }

    if (pillar.key === 'debt') {
        const monthly = number('monthly_sen');

        if (!monthly) {
            return {
                detail: 'No active BNPL or loan payments.',
                tip: 'Keeping debt payments low protects your cashflow.',
            };
        }

        const base = pillar.figures.basis === 'income' ? 'income' : 'available funds';
        const share = pillar.figures.load_percent === null ? '' : `, ${number('load_percent')}% of your ${base}`;

        return {
            detail: `${formatRM(monthly)} a month goes to BNPL and loans${share}.`,
            tip: full
                ? 'Your debt payments are at a comfortable level.'
                : 'Aim for 15% or less. Avoid new instalments until some are paid off.',
        };
    }

    const overdue = number('overdue');
    const titles = (pillar.figures.overdue_titles as string[] | null) ?? [];

    return {
        detail: overdue
            ? `${number('paid')} paid, ${overdue} past due: ${titles.join(', ')}${overdue > titles.length ? ' and more' : ''}.`
            : 'Nothing is past due.',
        tip: overdue ? 'Pay the overdue items, then tick them in Plans.' : 'Keep ticking bills off as you pay them.',
    };
};
