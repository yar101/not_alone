/**
 * Decimal-safe Half-Up rounding matching PHP PHP_ROUND_HALF_UP.
 * Avoids IEEE-754 drift (e.g. 1.005 * 100 = 100.49999999999999).
 *
 * @param {number|string} val
 * @param {number} decimals
 * @returns {number}
 */
export function roundHalfUp(val, decimals = 2) {
    const num = Number(val);
    if (!Number.isFinite(num)) return 0;
    const factor = 10 ** decimals;
    const sign = num < 0 ? -1 : 1;
    const abs = Math.abs(num);
    return sign * (Math.round(Number(`${abs}e+${decimals}`)) / factor);
}

/**
 * Format a numeric amount into Russian currency format with exactly 2 decimals.
 * Used for accounting, wallets, transactions, payouts, and КУДиР.
 *
 * @param {number|string} val
 * @returns {string} e.g. "1 500,00"
 */
export function formatMoney(val) {
    const num = roundHalfUp(val, 2);
    return num.toLocaleString('ru-RU', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

/**
 * Smart storefront formatting: hides ",00" for whole numbers,
 * keeps 2 decimals when kopecks are non-zero (e.g. "1 500" vs "1 517,50").
 *
 * @param {number|string} val
 * @returns {string}
 */
export function formatDisplayMoney(val) {
    const num = roundHalfUp(val, 2);
    const hasDecimals = num % 1 !== 0;
    return num.toLocaleString('ru-RU', {
        minimumFractionDigits: hasDecimals ? 2 : 0,
        maximumFractionDigits: hasDecimals ? 2 : 0,
    });
}
