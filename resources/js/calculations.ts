import tables from './financingLimits.json' with { type: 'json' }
import type { Loan } from './portal'

export type Year = 2026 | 2027
export const normYear = (date: string): Year => (date >= '2027' ? 2027 : 2026)
export const tax = {
    2026: { low: 35.75, high: 37.56, firstLimit: 38883, secondLimit: 78426, limit: 1350000, hillen: 0.71867 },
    2027: { low: 35.84, high: 38.02, firstLimit: 39337, secondLimit: 80819, limit: 1370000, hillen: 0.67067 },
}
export const topTaxRate = 49.5

// Salaries, borrowing limits and property values are euros. Loan schedules and costs are cents.
export function salary(pay: number, periods: number, holiday: number, bonus: number) {
    return Math.round(pay * periods * (100 + holiday) + bonus * 100) / 100
}

function annuityFactor(annual: number, months: number) {
    const rate = annual / 1200
    return rate ? -Math.expm1(-months * Math.log1p(rate)) / rate : months
}

// Bijlage 1, tabel 1. Adjacent identical income rows are stored only once.
// https://zoek.officielebekendmakingen.nl/stcrt-2025-36471.html
// https://zoek.officielebekendmakingen.nl/stcrt-2026-38415.html
export function maximum(
    year: Year,
    income: number,
    rate: number,
    short: boolean,
    costs: number,
    single: boolean,
    label: number,
    value: number,
) {
    const testRate = short ? Math.max(5, rate) : rate
    const table: Record<number, number[]> = tables[year]
    const rows = Object.keys(table).map(Number)
    const threshold = rows.filter((n) => n <= income).at(-1) ?? rows[0]
    const column = Math.max(0, Math.min(11, Math.ceil(testRate * 2) - 3))
    const share = table[threshold][column]
    const budget = Math.max(0, (income * share) / 1200 - costs)
    const allowance = single && income > rows[0] ? (year === 2026 ? 17000 : 18000) : 0
    const limit = budget > 0 ? Math.floor(budget * annuityFactor(testRate, 360) + allowance + label) : 0
    const amount = value > 0 ? Math.min(limit, Math.floor(value)) : limit
    return { amount, limit, share, allowance, testRate, budget, payment: amount / annuityFactor(rate, 360) }
}

export function later(date: string, days: number) {
    const d = new Date(date + 'T00:00:00Z')
    d.setUTCDate(d.getUTCDate() + days)
    return d.toISOString().slice(0, 10)
}

// Compare the interest counted from each booking date, including its first day.
export function delaySaving(
    amount: number,
    start: string,
    end: string,
    rate: number,
    bankDays: boolean,
    loan?: Loan,
) {
    let saving = 0
    for (
        let period = start.slice(0, 7);
        period <= end.slice(0, 7);
        period = later(period + '-01', 32).slice(0, 7)
    ) {
        const calendar = new Date(Date.UTC(+period.slice(0, 4), +period.slice(5), 0)).getUTCDate()
        const days = bankDays ? 30 : calendar
        const last =
            bankDays && loan?.combine_first_payment && loan.start.startsWith(period) ? calendar : days
        const apr =
            loan?.depot_mode === 'drawn'
                ? (loan.schedule.find((r) => r.period === period)?.rate ?? rate)
                : rate
        function interest(date: string) {
            const count = date.startsWith(period)
                ? last + 1 - Math.min(last, Number(date.slice(8)))
                : date.slice(0, 7) < period
                  ? days
                  : 0
            return Math.round((amount * apr * count) / (120000 * days))
        }
        saving += interest(start) - interest(end)
    }
    return saving
}

export function monthlyPart(loan: Loan, month: string, after: boolean) {
    const index = loan.schedule.findIndex((row) => row.date.startsWith(month))
    const row = loan.schedule[index]
    const closing =
        after &&
        loan.depot_total > 0 &&
        (loan.depot_available > 0 || loan.depot_held > 0 || row?.depot_credit > 0)
    let gross = row?.amount ?? 0
    let interest = row?.interest ?? 0
    const credit = closing ? 0 : (row?.depot_credit ?? 0)
    if (closing && row && loan.depot_mode === 'drawn' && loan.depot_available) {
        const debt = loan.balance + loan.depot_available + (row.paid ? gross - interest : 0)
        const remaining = loan.schedule.length - index
        interest = Math.round((debt * row.rate) / 120000)
        gross =
            remaining === 1
                ? debt + interest
                : row.paused || loan.method === 'interest'
                  ? interest
                  : loan.method === 'linear'
                    ? interest + Math.round(debt / remaining)
                    : Math.round(debt / annuityFactor(row.rate / 100, remaining))
    }
    const gift = closing
        ? loan.gift_mode === 'both'
            ? gross
            : loan.gift_mode === 'principal'
              ? gross - interest
              : loan.gift_mode === 'interest'
                ? interest
                : 0
        : row
          ? row.gift_target - row.extra_target
          : 0
    return { gross, interest, credit, gift, payment: gross - credit }
}

function annualForfait(year: Year, woz: number) {
    const { limit } = tax[year]
    return (
        woz > limit
            ? limit * 0.0035 + (woz - limit) * 0.0235
            : woz *
              (woz <= 12500
                  ? 0
                  : woz <= 25000
                    ? 0.001
                    : woz <= 50000
                      ? 0.002
                      : woz <= 75000
                        ? 0.0025
                        : 0.0035)
    )
}

export function taxBenefit(year: Year, interest: number, woz: number, bracket: number) {
    if (!bracket) return 0
    const { high, hillen } = tax[year]
    const forfait = (annualForfait(year, woz) * 100) / 12
    return Math.round(
        (Math.max(0, interest) * Math.min(high, bracket) -
            (forfait - Math.max(0, forfait - interest) * hillen) * bracket) /
            100,
    )
}

function boxOneTax(year: Year, income: number) {
    const { low, high, firstLimit, secondLimit } = tax[year]
    return (
        (Math.max(0, Math.min(income, firstLimit)) * low +
            Math.max(0, Math.min(income, secondLimit) - firstLimit) * high +
            Math.max(0, income - secondLimit) * topTaxRate) /
        100
    )
}

export function taxBenefitFromIncome(year: Year, interest: number, woz: number, income: number) {
    const { high, secondLimit, hillen } = tax[year]
    const annualInterest = (Math.max(0, interest) * 12) / 100
    const housingIncome = annualForfait(year, woz) - annualInterest
    const taxableIncome = income + housingIncome - Math.max(0, housingIncome) * hillen
    // The top-rate adjustment only applies to interest that reduced income in the top bracket.
    const cappedInterest = Math.min(annualInterest, Math.max(0, taxableIncome + annualInterest - secondLimit))
    const adjustment = (cappedInterest * (topTaxRate - high)) / 100
    return Math.round(((boxOneTax(year, income) - boxOneTax(year, taxableIncome) - adjustment) * 100) / 12)
}
