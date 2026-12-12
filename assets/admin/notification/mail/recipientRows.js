// Pure helpers of the recipients field. A row keeps the shape stored with the form: { type, email, name, receiverType, conditions }.
export const RECEIVER_TYPES = ['to', 'cc', 'bcc'];

export function newRecipient() {
  return { type: 'receiver', email: '', name: null, receiverType: 'to', conditions: null };
}

export function rowsOf(value) {
  return Array.isArray(value) ? value.filter((row) => row && typeof row === 'object') : [];
}

export const receiverTypeOf = (row) => (RECEIVER_TYPES.includes(row?.receiverType) ? row.receiverType : 'to');

/** An emptied name is stored as null, like a name that was never filled in. */
export const nameOf = (text) => (typeof text === 'string' && text.trim() !== '' ? text : null);
