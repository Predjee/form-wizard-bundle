import { color, focusRing, motion, radius, shadow, space } from '../ui/tokens';

// One stylesheet for the settings document and its controls: focus rings, hover, the switch and the
// narrow-screen index need selectors that inline styles cannot express. Every class starts with `yh-`.
export const SETTINGS_CSS = `
/* The index and the columns follow the width the screen has, with or without Sulu's navigation open. */
.yh-doc-host { container: hive-settings / inline-size; }
.yh-doc { display: grid; grid-template-columns: 260px minmax(0, 760px); gap: 40px; align-items: start; padding: ${space.xl}px 0; color: ${color.ink}; font-size: 15px; line-height: 1.5; }
.yh-doc--single { grid-template-columns: minmax(0, 1060px); }
.yh-doc :focus-visible { outline: ${focusRing.outline}; outline-offset: ${focusRing.offset}; box-shadow: ${focusRing.halo}; }
.yh-index { position: sticky; top: ${space.l}px; }
.yh-index ol { display: grid; gap: ${space.xs}px; list-style: none; margin: 0; padding: 0; }
.yh-index a { display: block; padding: 10px 16px; border: 1px solid transparent; border-radius: 22px; color: ${color.ink}; text-decoration: none; transition: background-color ${motion.duration} ease, border-color ${motion.duration} ease, box-shadow ${motion.duration} ease; }
.yh-index a:hover { background: ${color.sunk}; }
.yh-index a[aria-current="true"] { border-color: ${color.line}; background: ${color.paper}; box-shadow: ${shadow.rest}; }
.yh-index__name { display: flex; align-items: center; gap: ${space.s}px; font-weight: 600; }
.yh-index__name::before { content: ""; flex: none; width: 8px; height: 8px; border-radius: 50%; background: ${color.lineStrong}; transition: background-color ${motion.duration} ease; }
.yh-index a[aria-current="true"] .yh-index__name::before { background: ${color.accent}; }
.yh-index__summary { display: block; margin: 1px 0 0 16px; color: ${color.muted}; font-size: 13.5px; overflow-wrap: anywhere; }
.yh-index__mark { margin-left: auto; padding: 1px 8px; border-radius: ${radius.pill}px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.yh-index__mark--changed { background: ${color.accentWash}; color: ${color.accentInk}; }
.yh-index__mark--error { background: ${color.badWash}; color: ${color.bad}; }
.yh-index__mark--attention { background: ${color.waitWash}; color: ${color.wait}; }
.yh-index__group { margin: 20px 0 6px 16px; color: ${color.muted}; font-size: 13px; }
.yh-section { margin-bottom: ${space.xxl}px; padding: 32px 32px ${space.xl + 4}px; border: 1px solid ${color.line}; border-radius: ${radius.card + 6}px; background: ${color.paper}; box-shadow: ${shadow.rest}; scroll-margin-top: ${space.l}px; }
.yh-section--technical { border-style: dashed; border-color: ${color.lineStrong}; box-shadow: none; }
.yh-section h2 { margin: 0; font-size: 20px; font-weight: 700; letter-spacing: -.01em; }
.yh-section__lead { max-width: 62ch; margin: ${space.xs}px 0 20px; color: ${color.muted}; }
.yh-fields { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 18px ${space.xl}px; }
.yh-field { min-width: 0; }
.yh-field [class*="addButtonContainer"] { text-align: left; }
.yh-field [class*="addButtonContainer"] [class*="addButton"] { margin-left: 0; }
.yh-field--dependent { padding-left: ${space.l}px; border-left: 2px solid ${color.accentWash}; }
.yh-hint { display: block; max-width: 62ch; margin-top: 6px; color: ${color.muted}; font-size: 13.5px; }
.yh-error { margin: 6px 0 0; color: ${color.bad}; font-size: 14px; font-weight: 600; }
.yh-switch-row { display: flex; align-items: flex-start; gap: 14px; }
.yh-switch-row__text { cursor: pointer; }
.yh-switch-row__text .yh-hint { margin-top: 0; }
.yh-savebar { position: sticky; z-index: 5; bottom: ${space.l}px; display: flex; flex-wrap: wrap; align-items: center; gap: ${space.m}px; margin-top: -${space.m}px; padding: 10px 10px 10px 22px; border: 1px solid ${color.line}; border-radius: ${radius.pill}px; background: ${color.paper}; box-shadow: ${shadow.lifted}; }
.yh-savebar[data-dirty="true"] { border-color: ${color.accent}; }
.yh-savebar__status { display: flex; align-items: center; gap: ${space.s}px; margin: 0 auto 0 0; color: ${color.muted}; font-size: 14px; font-weight: 600; }
.yh-savebar[data-dirty="true"] .yh-savebar__status { color: ${color.accentInk}; }
.yh-savebar__status::before { content: ""; flex: none; width: 8px; height: 8px; border-radius: 50%; background: ${color.ok}; }
.yh-savebar[data-dirty="true"] .yh-savebar__status::before { background: ${color.accent}; }
.yh-savebar__actions { display: flex; gap: ${space.s}px; }
.yh-savebar__tick { display: grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; background: ${color.okWash}; color: ${color.ok}; animation: yh-saved 700ms ${motion.ease}; }
.yh-savebar[data-saved="true"] .yh-savebar__status { color: ${color.ok}; }
.yh-savebar[data-saved="true"] .yh-savebar__status::before { display: none; }
@keyframes yh-saved { from { opacity: 0; transform: scale(.4) rotate(-20deg); } }
@media (prefers-reduced-motion: reduce) {
  .yh-savebar__tick { animation: none; }
  .yh-index a, .yh-index__name::before { transition: none; }
}
@container hive-settings (max-width: 820px) {
  .yh-doc { grid-template-columns: minmax(0, 1fr); gap: ${space.xl}px; }
  .yh-index { position: static; }
  .yh-index ol { display: flex; gap: ${space.s}px; overflow-x: auto; padding: 2px 2px ${space.s}px; }
  .yh-index a { padding: 8px 16px; border-color: ${color.line}; border-radius: ${radius.pill}px; background: ${color.paper}; white-space: nowrap; }
  .yh-index a[aria-current="true"] { border-color: ${color.ink}; }
  .yh-index__summary, .yh-index__group { display: none; }
}
@container hive-settings (max-width: 760px) {
  .yh-fields { grid-template-columns: minmax(0, 1fr); }
  .yh-fields > .yh-field { grid-column: 1 / -1 !important; }
  .yh-section { padding: 22px 20px; }
  .yh-savebar { border-radius: ${radius.card}px; }
}
`;
