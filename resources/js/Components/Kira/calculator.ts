export const OPERATORS = ['+', '−', '×', '÷'] as const;

export type Operator = (typeof OPERATORS)[number];

const isExpression = (input: string) => /\d\s*[+−×÷*/-]/.test(input);

/**
 * Work out an amount such as "12.50+8×2". Multiplying and dividing come first. Returns
 * ringgit to two decimals, the input unchanged when it is not a sum, and null when the
 * sum cannot be worked out.
 */
export const evaluate = (input: string): string | null => {
    const clean = input
        .replace(/RM|,|\s/gi, '')
        .replace(/−/g, '-')
        .replace(/×/g, '*')
        .replace(/÷/g, '/')
        // A trailing operator is still being typed.
        .replace(/[+\-*/]$/, '');

    if (!isExpression(input)) {
        return input;
    }

    if (!/^\d*\.?\d+\.?([+\-*/]\d*\.?\d+\.?)*$/.test(clean)) {
        return null;
    }

    const tokens = clean.split(/([+\-*/])/);
    const terms: number[] = [Number(tokens[0])];

    for (let i = 1; i < tokens.length; i += 2) {
        const operator = tokens[i];
        const value = Number(tokens[i + 1]);

        if (operator === '+' || operator === '-') {
            terms.push(operator === '+' ? value : -value);
        } else {
            const last = terms.pop()!;
            terms.push(operator === '*' ? last * value : last / value);
        }
    }

    const total = terms.reduce((sum, term) => sum + term, 0);

    // Rounded to whole sen so floating point noise never reaches the ledger.
    return Number.isFinite(total) ? (Math.round(total * 100) / 100).toFixed(2) : null;
};
