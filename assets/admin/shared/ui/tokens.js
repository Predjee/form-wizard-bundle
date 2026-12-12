// Design tokens for every Yiggle Hive admin screen, in the Yiggle Hive brand.
export const color = {
  ink: '#0F172A',
  muted: '#5B6B82',
  // Icons, placeholders and dividers only: below AA as text.
  faint: '#94A3B8',
  paper: '#FFFFFF',
  canvas: '#FAF9F6',
  sunk: '#F3F1EC',
  line: '#E7E3DA',
  lineStrong: '#D6D0C4',
  // A fill, border or icon; text in the accent colour is accentInk.
  accent: '#F5A524',
  accentInk: '#B45309',
  accentWash: '#FEF3DC',
  ok: '#1E7A4C',
  okWash: '#E4F4EA',
  okLine: '#A9D8BD',
  wait: '#8A5100',
  waitWash: '#FDF0D9',
  waitLine: '#F0C987',
  bad: '#B42318',
  badWash: '#FDECEA',
  badLine: '#F2B8B1',
  info: '#1D4ED8',
  infoWash: '#E8EEFD',
  infoLine: '#B9C9F7',
  halo: 'rgba(245, 165, 36, 0.45)',
  backdrop: 'rgba(15, 23, 42, 0.45)',
  shadowSoft: 'rgba(15, 23, 42, 0.05)',
  shadowStrong: 'rgba(15, 23, 42, 0.12)',
};

/** Background of an avatar, picked per person; initials are ink on every one. */
export const avatarColors = ['#FDE7B5', '#D6E9FF', '#DCF2E3', '#F6DDE8', '#E6E1FA'];

/**
 * Every text colour with the backgrounds it may stand on; each pair reaches WCAG 2.2 AA (4.5:1). A pair that is
 * not listed is not used for text.
 */
export const textOn = {
  ink: ['paper', 'canvas', 'sunk', 'accent', 'accentWash', 'okWash', 'waitWash', 'badWash', 'infoWash', ...avatarColors],
  muted: ['paper', 'canvas', 'sunk'],
  paper: ['ink', 'accentInk', 'ok', 'bad', 'info'],
  accentInk: ['paper', 'canvas', 'accentWash'],
  ok: ['paper', 'okWash'],
  wait: ['paper', 'waitWash'],
  bad: ['paper', 'canvas', 'badWash'],
  info: ['paper', 'infoWash'],
};

export const font = { family: "Inter, system-ui, -apple-system, 'Segoe UI', sans-serif", mono: 'ui-monospace, SFMono-Regular, Menlo, monospace' };

export const fontSize = { small: 13, body: 15, title: 18 };

export const space = { xs: 4, s: 8, m: 12, l: 20, xl: 28, xxl: 40 };

export const radius = { field: 12, card: 18, pill: 999 };

export const controlHeight = { regular: 40, small: 32 };

export const shadow = {
  rest: `0 1px 2px ${color.shadowSoft}, 0 6px 18px ${color.shadowSoft}`,
  lifted: `0 2px 4px ${color.shadowStrong}, 0 14px 30px ${color.shadowStrong}`,
};

export const motion = { duration: '200ms', ease: 'cubic-bezier(.34, 1.4, .64, 1)' };

export const focusRing = { outline: `2px solid ${color.ink}`, offset: '2px', halo: `0 0 0 6px ${color.halo}` };

/** Read by screen readers, not shown: a heading or label the layout already makes clear to the eye. */
export const visuallyHidden = {
  position: 'absolute', width: 1, height: 1, margin: -1, padding: 0, overflow: 'hidden', clip: 'rect(0 0 0 0)', whiteSpace: 'nowrap', border: 0,
};
