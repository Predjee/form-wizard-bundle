import assert from 'node:assert/strict';
import { test } from 'node:test';
import { DISCOUNT_KINDS, viewOfKind } from '../../assets/admin/commerce/discounts/discountKinds.js';

const views = { codeView: 'code view', seriesView: 'series view' };

test('the kind choice offers one code first, then a series', () => {
  assert.deepEqual(DISCOUNT_KINDS, ['code', 'series']);
});

test('a kind opens the view of that kind', () => {
  assert.equal(viewOfKind('code', views), 'code view');
  assert.equal(viewOfKind('series', views), 'series view');
});
