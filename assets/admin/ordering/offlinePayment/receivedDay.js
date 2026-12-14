// The day an editor received money paid in cash or by transfer, as `YYYY-MM-DD` in the editor's own calendar.

export function isoDay(date) {
  const pad = (value) => String(value).padStart(2, '0');

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function dateOfDay(day) {
  const [year, month, date] = day.split('-').map(Number);

  return new Date(year, month - 1, date);
}

const DAY = /^\d{4}-\d{2}-\d{2}$/;

/** Not before the order was placed and not after today; the server checks the same. */
export function isReceivableDay(day, placedOn, today) {
  return typeof day === 'string' && DAY.test(day) && day >= placedOn && day <= today;
}
