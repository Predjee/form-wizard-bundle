import assert from 'node:assert/strict';
import { test } from 'node:test';
import { isValidStartDate, isoDate, rateFromFinding, ratesOf, suggestedRate, toPpm } from '../../assets/admin/tax/taxRates.js';

// Same cases as TaxRatePercentageTest, so the admin refuses what the server refuses.
test('a percentage becomes parts per million without floats', () => {
  assert.equal(toPpm('21'), 210000);
  assert.equal(toPpm('5.5'), 55000);
  assert.equal(toPpm('5,55'), 55500);
  assert.equal(toPpm('8.875'), 88750);
  assert.equal(toPpm(' 0 '), 0);
  assert.equal(toPpm('100'), 1000000);
  assert.equal(toPpm(9), 90000);
});

test('a rate outside 0 to 100% or with more decimals is refused', () => {
  for (const value of ['100.01', '101', '-1', '5.55555', 'abc', '', '1e2', null, 9.5]) {
    assert.equal(toPpm(value), null, String(value));
  }
});

test('a start date is a real date from today on', () => {
  const today = new Date(2027, 0, 15);
  assert.equal(isoDate(today), '2027-01-15');
  assert.equal(isValidStartDate('2027-01-15', today), true);
  assert.equal(isValidStartDate('2027-07-01', today), true);
  assert.equal(isValidStartDate('2027-01-14', today), false);
  assert.equal(isValidStartDate('2027-02-30', today), false);
  assert.equal(isValidStartDate('15-01-2027', today), false);
  assert.equal(isValidStartDate(undefined, today), false);
});

test('the rates payload is read defensively', () => {
  assert.deepEqual(ratesOf({
    country: 'NL',
    canEdit: true,
    categories: [
      {
        category: 'standard',
        current: { id: null, rate: '21', since: '2012-10-01', setByYou: false, removable: false },
        upcoming: [{ id: 4, rate: '22', since: '2027-07-01', setByYou: true, removable: true }, { rate: 5 }],
      },
      { current: null },
    ],
    types: [{ category: 'standard', suggestion: '21' }, { category: 'reduced_2', suggestion: null }, { suggestion: '9' }],
  }), {
    country: 'NL',
    canEdit: true,
    categories: [{
      category: 'standard',
      current: { id: null, rate: '21', since: '2012-10-01', setByYou: false, removable: false },
      upcoming: [{ id: 4, rate: '22', since: '2027-07-01', setByYou: true, removable: true }],
    }],
    types: [{ category: 'standard', suggestion: '21' }, { category: 'reduced_2', suggestion: null }],
    findings: [],
  });
  assert.deepEqual(ratesOf(null), { country: '', canEdit: false, categories: [], types: [], findings: [] });
});

test('a new rate starts from the rate in force, or empty for a type the country has none of', () => {
  const types = [{ category: 'standard', suggestion: '21' }, { category: 'reduced_2', suggestion: null }];
  assert.equal(suggestedRate(types, 'standard'), '21');
  assert.equal(suggestedRate(types, 'reduced_2'), '');
  assert.equal(suggestedRate(types, 'unknown'), '');
});

test('a finding is read defensively and only a single standard rate can be taken over', () => {
  const finding = { id: 3, country: 'BE', category: 'standard', kind: 'standard_differs', appliesOn: '2028-01-01', startsOn: '2028-01-01', official: ['22'], yours: '21', canBeAdded: true };
  const { findings } = ratesOf({ findings: [
    finding,
    { ...finding, kind: 'standard_ambiguous', official: ['19', '21'], canBeAdded: true },
    { ...finding, kind: 'unknown' },
    { ...finding, official: [22] },
    null,
  ] });

  assert.equal(findings.length, 2);
  assert.equal(findings[0].canBeAdded, true);
  assert.equal(findings[1].canBeAdded, false);
  assert.deepEqual(rateFromFinding(findings[0]), { country: 'BE', category: 'standard', rate: '22', validFrom: '2028-01-01' });
});
