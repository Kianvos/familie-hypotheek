import assert from 'node:assert/strict'
import test from 'node:test'
import {
    delaySaving, later, maximum, monthlyPart, salary, taxBenefit, taxBenefitFromIncome,
} from '../../resources/js/calculations.ts'

test('monthly and four-week salaries include holiday pay and fixed extras once', () => {
    assert.equal(salary(3000, 12, 8, 3000), 41880)
    assert.equal(salary(2000, 13, 8, 0), 28080)
})

test('income, rate bands, single allowance, obligations and home value limit borrowing', () => {
    const base = maximum(2026, 60000, 4, false, 0, false, 0, 0)
    assert.equal(base.share, 22.6)
    assert.equal(base.budget, 1130)
    assert.equal(maximum(2026, 60000, 4, false, 0, true, 5000, 0).limit, base.limit + 22000)
    assert.equal(maximum(2026, 60000, 4, true, 0, false, 0, 0).testRate, 5)
    assert.equal(maximum(2027, 60000, 4, false, 0, false, 0, 200000).amount, 200000)
    assert.equal(maximum(2027, 60000, 4, false, 1200, true, 0, 0).amount, 0)
})

test('delays across months use the selected day count', () => {
    assert.equal(later('2028-02-28', 2), '2028-03-01')
    assert.equal(delaySaving(1000000, '2026-07-15', '2026-07-16', 360, true), 100)
    assert.equal(delaySaving(1000000, '2026-07-31', '2026-08-02', 360, false), 194)
})

test('fully financed and drawn depots affect payments differently', () => {
    const row = { date: '2026-05-01', amount: 80000, interest: 30000, depot_credit: 10000, rate: 300 }
    const loan = { schedule: [row, row], depot_total: 4000000, depot_available: 4000000, balance: 8000000, method: 'interest' }
    assert.equal(monthlyPart(loan, '2026-05', false).payment, 70000)
    assert.equal(monthlyPart({...loan, depot_mode:'full'}, '2026-05', true).payment, 80000)
    assert.equal(monthlyPart({...loan, depot_mode:'drawn'}, '2026-05', true).payment, 30000)
    assert.equal(taxBenefit(2026, 50000, 0, 49.5), 18780)
    assert.equal(taxBenefit(2026, 50000, 240000, 35.75), 15373)
})

test('annual income applies the tax rates on either side of the first bracket', () => {
    assert.equal(taxBenefitFromIncome(2026, 50000, 0, 0), 0)
    assert.equal(taxBenefitFromIncome(2026, 50000, 0, 35000), 17875)
    assert.equal(taxBenefitFromIncome(2026, 50000, 0, 40000), 18043)
    assert.equal(taxBenefitFromIncome(2027, 50000, 0, 40000), 18040)
})

test('the top bracket caps the interest deduction while including the property addition', () => {
    assert.equal(taxBenefitFromIncome(2026, 50000, 240000, 78000), 15739)
    assert.equal(taxBenefitFromIncome(2026, 50000, 240000, 100000), 15315)
    assert.equal(taxBenefitFromIncome(2027, 50000, 0, 100000), 19010)
})

test('the small mortgage relief reduces the taxable property addition', () => {
    assert.equal(taxBenefitFromIncome(2026, 0, 240000, 60000), -740)
    assert.equal(taxBenefitFromIncome(2027, 0, 240000, 60000), -876)
})
