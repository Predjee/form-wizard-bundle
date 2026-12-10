// Design tokens for every Yiggle Hive admin screen, aligned with Sulu's admin palette.
export const color = {
  text: '#333',
  muted: '#666',
  border: '#e1e1e1',
  accent: '#52b6ca',
  accentStrong: '#1d7f93',
  accentInk: '#1a7386',
  accentWash: '#eaf6f9',
  // Text on accentWash, and the track of a switch that is off: 3:1 or more against white (WCAG 1.4.11).
  infoText: '#14505d',
  controlOff: '#7d8b93',
  canvas: '#f3f5f6',
  borderStrong: '#c5ccd1',
  error: '#cf3839',
  surface: '#fff',
  surfaceSubtle: '#fafafa',
  warningBorder: '#f0c36d',
  warningSurface: '#fdf6e3',
  warningText: '#8a5300',
  successBorder: '#9fd3a8',
  successSurface: '#eef8f0',
  successText: '#1e6b2f',
  dangerBorder: '#eca5a5',
  dangerSurface: '#fdf0f0',
  dangerText: '#a12828',
  backdrop: 'rgba(0, 0, 0, 0.4)',
};

export const space = { xs: 4, s: 8, m: 12, l: 16, xl: 24, xxl: 32 };

export const fontSize = { small: 12, body: 14, title: 16 };

export const radius = { control: 3, panel: 8, pill: 10 };

export const shadow = { card: '0 1px 2px rgba(0, 0, 0, 0.04)', dialog: '0 8px 24px rgba(0, 0, 0, 0.2)' };

/** Read by screen readers, not shown: a heading or label the layout already makes clear to the eye. */
export const visuallyHidden = {
  position: 'absolute', width: 1, height: 1, margin: -1, padding: 0, overflow: 'hidden', clip: 'rect(0 0 0 0)', whiteSpace: 'nowrap', border: 0,
};
