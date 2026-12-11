import {
  color, controlHeight, ensureStylesheet, focusRing, font, fontSize, motion, radius, shadow, space,
} from '../../shared/ui';

// Layout, row states, the pane header and the timeline of the inbox: what inline styles cannot express.
const INBOX_CSS = `
.hive-inbox { display: grid; grid-template-columns: minmax(300px, 420px) minmax(0, 1fr); gap: ${space.l}px; align-items: start; color: ${color.ink}; font-family: ${font.family}; font-size: ${fontSize.body}px; -webkit-font-smoothing: antialiased; }
.hive-inbox--narrow { display: block; }
.yh-card.hive-inbox__list { display: flex; flex-direction: column; gap: 14px; min-width: 0; padding: ${space.l}px; }
.yh-card.hive-inbox__pane { min-width: 0; padding: 0; }
.hive-inbox__pane:focus-visible, .hive-inbox__rows:focus-visible { outline: ${focusRing.outline}; outline-offset: ${focusRing.offset}; box-shadow: ${focusRing.halo}; }
.hive-inbox__rows { display: flex; flex-direction: column; gap: ${space.xs}px; max-height: calc(100vh - 360px); min-height: 160px; margin: 0 -${space.s}px; padding: ${space.xs}px ${space.s}px; overflow-y: auto; list-style: none; border-radius: ${radius.field}px; }
.hive-inbox__more { align-self: center; }
.hive-inbox__empty { display: grid; gap: ${space.m}px; justify-items: start; padding: ${space.s}px 0; color: ${color.muted}; }
.hive-inbox__empty p { margin: 0; }
.hive-inbox__empty p:first-child { color: ${color.ink}; font-weight: 600; }
.hive-inbox__hint { margin: 0; padding: ${space.xl}px; color: ${color.muted}; }
.hive-inbox__error { margin: 0; color: ${color.bad}; }
.hive-inbox__back { padding: ${space.m}px ${space.l}px 0; }

.hive-inbox__find { display: flex; align-items: center; gap: ${space.s}px; }
.hive-inbox__find .yh-search { flex: 1; min-width: 0; }

.yh-popover:has(.hive-filter) { width: 380px; }
.hive-filter { display: grid; gap: 18px; max-height: min(60vh, 560px); margin: 0 -${space.s}px; padding: 2px ${space.s}px; overflow-y: auto; }
.hive-filter__group { min-width: 0; margin: 0; padding: 0; border: 0; }
.hive-filter__legend { margin: 0 0 ${space.s}px; padding: 0; color: ${color.ink}; font-size: ${fontSize.small}px; font-weight: 700; }
.hive-pills { display: flex; flex-wrap: wrap; gap: 6px; }
.hive-pill { position: relative; display: inline-flex; align-items: center; gap: 6px; min-height: ${controlHeight.small}px; padding: 0 14px; border: 1px solid ${color.lineStrong}; border-radius: ${radius.pill}px; background: ${color.paper}; color: ${color.ink}; font-size: 14px; font-weight: 600; cursor: pointer; transition: background-color ${motion.duration} ease, border-color ${motion.duration} ease; }
.hive-pill:hover { border-color: ${color.ink}; }
.hive-pill__input { position: absolute; width: 1px; height: 1px; margin: 0; opacity: 0; pointer-events: none; }
.hive-pill:has(.hive-pill__input:checked) { padding-left: 10px; border-color: ${color.accent}; background: ${color.accentWash}; }
.hive-pill:has(.hive-pill__input:focus-visible) { outline: ${focusRing.outline}; outline-offset: ${focusRing.offset}; box-shadow: ${focusRing.halo}; }
.hive-filter__period { display: grid; grid-template-columns: 1fr 1fr; gap: ${space.s}px; margin-top: -${space.s}px; }
.hive-filter__date { display: grid; gap: ${space.xs}px; color: ${color.muted}; font-size: ${fontSize.small}px; font-weight: 600; }
.hive-filter__input { box-sizing: border-box; width: 100%; min-height: ${controlHeight.small + 4}px; margin: 0; padding: 0 10px; border: 1px solid ${color.lineStrong}; border-radius: ${radius.field}px; background: ${color.paper}; color: ${color.ink}; font: inherit; font-size: 14px; }
.hive-filter__input:focus { border-color: ${color.ink}; outline: none; box-shadow: ${focusRing.halo}; }
.hive-filter__actions { position: sticky; bottom: -2px; display: flex; justify-content: flex-end; gap: ${space.s}px; padding: ${space.s}px 0 2px; border-top: 1px solid ${color.line}; background: ${color.paper}; }

.hive-row { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: ${space.m}px; align-items: center; padding: ${space.m}px 14px; border: 1px solid transparent; border-radius: ${radius.card - 4}px; cursor: pointer; transition: background-color ${motion.duration} ease, border-color ${motion.duration} ease, transform 250ms ${motion.ease}; }
.hive-row:hover { background: ${color.canvas}; transform: translateX(2px); }
.hive-row[aria-selected="true"] { border-color: ${color.waitLine}; background: ${color.accentWash}; }
.hive-row__main, .hive-row__meta { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.hive-row__meta { align-items: flex-end; gap: ${space.xs}px; }
.hive-row__title { overflow: hidden; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
.hive-row__sub, .hive-row__time { overflow: hidden; color: ${color.muted}; font-size: ${fontSize.small}px; text-overflow: ellipsis; white-space: nowrap; }
.hive-row[aria-selected="true"] .hive-row__sub, .hive-row[aria-selected="true"] .hive-row__time { color: ${color.ink}; }
.hive-row__amount { font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }

.hive-detail__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; padding: 22px 24px; border-bottom: 1px solid ${color.line}; border-radius: ${radius.card}px ${radius.card}px 0 0; background: linear-gradient(180deg, ${color.accentWash}, ${color.paper}); }
.hive-detail__who { display: flex; align-items: center; gap: 14px; min-width: 0; }
.hive-detail__who .yh-avatar { width: 52px; height: 52px; font-size: 17px; }
.hive-detail__name { margin: 0 0 ${space.xs}px; overflow-wrap: anywhere; font-size: 22px; font-weight: 800; letter-spacing: -.02em; line-height: 1.2; }
.hive-detail__tags { display: flex; flex-wrap: wrap; align-items: center; gap: ${space.s}px; }
.hive-detail__actions { display: flex; flex-wrap: wrap; align-items: center; gap: ${space.s}px; }
.hive-detail__blocks { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: ${space.l}px; padding: 24px; }
.hive-detail__error { margin: 0; padding: 24px; color: ${color.bad}; }

.hive-notice { grid-column: 1 / -1; margin: 0; padding: ${space.m}px 16px; border: 1px solid; border-radius: ${radius.field}px; }
.hive-notice--info { border-color: ${color.line}; background: ${color.sunk}; color: ${color.ink}; }
.hive-notice--pending { border-color: ${color.waitLine}; background: ${color.waitWash}; color: ${color.wait}; }
.hive-notice--problem { border-color: ${color.badLine}; background: ${color.badWash}; color: ${color.bad}; }

.hive-answers { display: grid; grid-template-columns: minmax(120px, 35%) minmax(0, 1fr); gap: ${space.s}px 18px; margin: 0; }
.hive-answers dt { color: ${color.ink}; }
.hive-answers dd { margin: 0; font-weight: 600; white-space: pre-wrap; overflow-wrap: anywhere; }
.hive-answers .hive-answers__wide { grid-column: 1 / -1; }
.hive-answers__step { margin: ${space.l}px 0 ${space.s}px; font-size: ${fontSize.body}px; font-weight: 700; }
.hive-answers__step:first-of-type { margin-top: 0; }
.hive-entries { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: ${space.s}px; margin: ${space.xs}px 0 0; padding: 0; list-style: none; }
.hive-entry { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: ${space.m}px; align-items: start; padding: ${space.s}px ${space.m}px; border: 1px solid ${color.line}; border-radius: ${radius.field}px; background: ${color.paper}; box-shadow: ${shadow.rest}; }
.hive-entry__number { min-width: 1.5em; color: ${color.muted}; font-weight: 700; font-variant-numeric: tabular-nums; }
.hive-entry dl { display: grid; grid-template-columns: minmax(80px, 40%) minmax(0, 1fr); gap: ${space.xs}px ${space.m}px; margin: 0; font-size: 14px; }
.hive-entry dt { color: ${color.muted}; }
.hive-entry dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }

.hive-amounts { margin: 0; font-variant-numeric: tabular-nums; }
.hive-amounts__row { display: flex; justify-content: space-between; align-items: baseline; gap: ${space.l}px; padding: 6px 0; }
.hive-amounts__row dt { overflow-wrap: anywhere; }
.hive-amounts__row dd { margin: 0; white-space: nowrap; }
.hive-amounts__detail { display: block; color: ${color.ink}; font-size: ${fontSize.small}px; opacity: .8; }
.hive-amounts__total { margin-top: ${space.s}px; padding-top: 10px; border-top: 1px dashed ${color.lineStrong}; font-size: 16px; font-weight: 800; }
.hive-footnote { margin: ${space.s}px 0 0; font-size: ${fontSize.small}px; }

.hive-documents { display: grid; gap: ${space.xs}px; margin: 0; padding: 0; list-style: none; }
.hive-documents li { display: flex; justify-content: space-between; align-items: baseline; gap: ${space.l}px; padding: 6px 0; border-bottom: 1px solid ${color.line}; }
.hive-documents a { color: ${color.accentInk}; font-weight: 700; white-space: nowrap; }
.hive-documents a:focus-visible { outline: ${focusRing.outline}; outline-offset: ${focusRing.offset}; }
.hive-section-actions { display: flex; flex-wrap: wrap; gap: ${space.s}px; margin-top: ${space.m}px; }
.hive-section-actions [role="alert"] { flex-basis: 100%; margin: 0; color: ${color.bad}; }

.hive-timeline { margin: 0; padding: 0 0 0 18px; border-left: 2px dashed ${color.lineStrong}; list-style: none; }
.hive-timeline li { position: relative; padding: 0 0 ${space.m}px ${space.m}px; }
.hive-timeline li:last-child { padding-bottom: 0; }
.hive-timeline li::before { content: ""; position: absolute; top: 6px; left: -26px; width: 12px; height: 12px; border: 3px solid ${color.accent}; border-radius: 50%; background: ${color.paper}; box-sizing: border-box; }
.hive-timeline time { display: block; font-size: ${fontSize.small}px; font-variant-numeric: tabular-nums; }

.hive-note { box-sizing: border-box; width: 100%; min-height: 96px; margin: 0; padding: ${space.m}px 14px; border: 1px solid ${color.lineStrong}; border-radius: ${radius.field}px; background: ${color.paper}; color: ${color.ink}; font: inherit; resize: vertical; }
.hive-note::placeholder { color: ${color.muted}; }
.hive-note:focus { border-color: ${color.ink}; outline: none; box-shadow: ${focusRing.halo}; }
.hive-note:disabled { background: ${color.canvas}; cursor: not-allowed; }
.hive-note__save { display: flex; justify-content: flex-end; margin-top: ${space.s}px; }

@media (max-width: 480px) {
  .yh-popover:has(.hive-filter) { width: auto; }
  .hive-filter { max-height: none; }
}
@media (max-width: 899px) {
  .hive-inbox__rows { max-height: none; }
  .hive-detail__head, .hive-detail__blocks { padding: ${space.l}px; }
}
@media (prefers-reduced-motion: reduce) {
  .hive-row, .hive-pill { transition: none; }
  .hive-row:hover { transform: none; }
}
`;

export function ensureInboxStyles() {
  ensureStylesheet('hive-inbox-styles', INBOX_CSS);
}
