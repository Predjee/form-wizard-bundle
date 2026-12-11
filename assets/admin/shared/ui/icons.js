// One stroke icon set on a 24 px grid; every shape inherits the stroke from the surrounding svg.
export const ICONS = {
  search: [['circle', { cx: 11, cy: 11, r: 7 }], ['path', { d: 'm20 20-3.5-3.5' }]],
  filter: [['path', { d: 'M4 6h16M7 12h10M10 18h4' }]],
  x: [['path', { d: 'M6 6l12 12M18 6 6 18' }]],
  plus: [['path', { d: 'M12 5v14M5 12h14' }]],
  check: [['path', { d: 'm5 12 5 5 9-10' }]],
  copy: [['rect', { x: 9, y: 9, width: 11, height: 11, rx: 3 }], ['path', { d: 'M5 15V6a2 2 0 0 1 2-2h8' }]],
  more: [['circle', { cx: 5, cy: 12, r: 1.2 }], ['circle', { cx: 12, cy: 12, r: 1.2 }], ['circle', { cx: 19, cy: 12, r: 1.2 }]],
  grip: [
    ['circle', { cx: 9, cy: 6, r: 1 }], ['circle', { cx: 15, cy: 6, r: 1 }], ['circle', { cx: 9, cy: 12, r: 1 }],
    ['circle', { cx: 15, cy: 12, r: 1 }], ['circle', { cx: 9, cy: 18, r: 1 }], ['circle', { cx: 15, cy: 18, r: 1 }],
  ],
  hex: [['path', { d: 'M12 2.5 20.5 7.3v9.4L12 21.5 3.5 16.7V7.3Z', fill: 'currentColor', stroke: 'none' }]],
  eye: [['path', { d: 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z' }], ['circle', { cx: 12, cy: 12, r: 3 }]],
  list: [
    ['circle', { cx: 5, cy: 7, r: 1.4 }], ['circle', { cx: 5, cy: 12, r: 1.4 }], ['circle', { cx: 5, cy: 17, r: 1.4 }],
    ['path', { d: 'M10 7h10M10 12h10M10 17h10' }],
  ],
  users: [
    ['circle', { cx: 9, cy: 8, r: 3.5 }], ['path', { d: 'M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5' }],
    ['circle', { cx: 17, cy: 9, r: 2.5 }], ['path', { d: 'M17.5 14.5c2.2.3 3.6 1.9 4 4.5' }],
  ],
  box: [['rect', { x: 4, y: 4, width: 16, height: 16, rx: 4 }], ['path', { d: 'm8.5 12 2.5 2.5 4.5-5' }]],
  inbox: [['path', { d: 'M3 13h5l1.5 3h5l1.5-3h5' }], ['path', { d: 'M5 5h14l2 8v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5Z' }]],
  pen: [['path', { d: 'M4 20h4L19 9l-4-4L4 16Z' }], ['path', { d: 'm13.5 6.5 4 4' }]],
  cog: [
    ['circle', { cx: 12, cy: 12, r: 3 }],
    ['path', { d: 'M12 2.5v3M12 18.5v3M4.2 6.2l2.1 2.1M17.7 15.7l2.1 2.1M2.5 12h3M18.5 12h3M4.2 17.8l2.1-2.1M17.7 8.3l2.1-2.1' }],
  ],
  chevronDown: [['path', { d: 'm6 9 6 6 6-6' }]],
  chevronLeft: [['path', { d: 'm15 6-6 6 6 6' }]],
  alert: [['path', { d: 'M12 3.5 2.5 20h19Z' }], ['path', { d: 'M12 10v4.5M12 17.5h.01' }]],
  mail: [['rect', { x: 3, y: 5, width: 18, height: 14, rx: 3 }], ['path', { d: 'm4 7 8 6 8-6' }]],
};
