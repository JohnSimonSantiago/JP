// Display helpers for registration fees (fee, bonus Coins, bonus time)
import { formatCoins, coinsLabel } from "@/utils/coins";

// 500 -> "500", 450.5 -> "450.50"
export function feeMoney(v) {
    const n = Number(v) || 0;
    return n.toLocaleString("en-PH", {
        minimumFractionDigits: Number.isInteger(n) ? 0 : 2,
        maximumFractionDigits: 2,
    });
}

// 180 -> "3 hours", 150 -> "2.5 hours"
export function bonusHours(minutes) {
    const h = Math.round((Number(minutes) / 60) * 100) / 100;
    return `${h} ${h === 1 ? "hour" : "hours"}`;
}

// "300 Coins and 3 hours", "no bonus"
export function bonusText(r) {
    const parts = [];
    if (r.bonus_coins > 0) parts.push(`${formatCoins(r.bonus_coins)} ${coinsLabel(r.bonus_coins)}`);
    if (r.bonus_minutes > 0) parts.push(bonusHours(r.bonus_minutes));
    return parts.join(" and ") || "no bonus";
}
