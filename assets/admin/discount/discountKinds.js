// The values are the server's `kind` of a row (DiscountAdminController).
export const DISCOUNT_KINDS = ['code', 'series'];

/**
 * `codeView` and `seriesView` are route options: the add views on the kind choice, the edit views on the view that
 * opens a row.
 *
 * @param {string} kind
 * @param {{codeView: string, seriesView: string}} views
 */
export function viewOfKind(kind, views) {
  return kind === 'series' ? views.seriesView : views.codeView;
}
