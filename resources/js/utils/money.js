/**
 * Format integer cents for display without floating point: 2500 -> "25.00".
 */
export function formatCents(cents) {
    const whole = Math.trunc(cents / 100);
    const rest = String(Math.abs(cents % 100)).padStart(2, '0');
    return `${whole.toLocaleString('en-US')}.${rest}`;
}
