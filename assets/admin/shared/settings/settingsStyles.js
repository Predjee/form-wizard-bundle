import { color, radius, space } from '../ui/tokens';

// One stylesheet for the settings document and its controls: focus rings, hover, the switch and the
// narrow-screen index need selectors that inline styles cannot express. Every class starts with `yh-`.
export const SETTINGS_CSS = `
.yh-doc { display: grid; grid-template-columns: 260px minmax(0, 760px); gap: 40px; align-items: start; padding: ${space.xl}px 0; color: ${color.text}; font-size: 15px; line-height: 1.5; }
.yh-doc--single { grid-template-columns: minmax(0, 1060px); }
.yh-doc :focus-visible { outline: none; box-shadow: 0 0 0 2px ${color.surface}, 0 0 0 4px ${color.accentInk}; }
.yh-index { position: sticky; top: ${space.l}px; }
.yh-index ol { list-style: none; margin: 0; padding: 0; border-left: 2px solid ${color.border}; }
.yh-index a { display: block; padding: 10px 14px 10px 16px; margin-left: -2px; border-left: 2px solid transparent; color: ${color.text}; text-decoration: none; }
.yh-index a:hover .yh-index__name { color: ${color.accentInk}; }
.yh-index a[aria-current="true"] { border-left-color: ${color.accentInk}; background: ${color.surface}; border-radius: 0 ${radius.panel}px ${radius.panel}px 0; }
.yh-index__name { display: flex; align-items: center; gap: ${space.s}px; font-weight: 600; }
.yh-index__summary { display: block; margin-top: 1px; color: ${color.muted}; font-size: 13.5px; overflow-wrap: anywhere; }
.yh-index__mark { margin-left: auto; font-size: 12px; font-weight: 600; }
.yh-index__mark--changed { color: ${color.accentInk}; }
.yh-index__mark--error { color: ${color.error}; }
.yh-index__mark--attention { color: ${color.warningText}; }
.yh-index__group { margin: 18px 0 6px 16px; color: ${color.muted}; font-size: 13px; }
.yh-section { margin-bottom: ${space.xl}px; padding: ${space.xl}px 28px 28px; border: 1px solid ${color.border}; border-radius: ${radius.panel}px; background: ${color.surface}; scroll-margin-top: ${space.l}px; }
.yh-section--technical { border-style: dashed; background: transparent; }
.yh-section h2 { margin: 0; font-size: 19px; font-weight: 700; }
.yh-section__lead { max-width: 62ch; margin: ${space.xs}px 0 20px; color: ${color.muted}; }
.yh-fields { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 18px ${space.xl}px; }
.yh-field { min-width: 0; }
.yh-field [class*="addButtonContainer"] { text-align: left; }
.yh-field [class*="addButtonContainer"] [class*="addButton"] { margin-left: 0; }
.yh-field--dependent { padding-left: ${space.l}px; border-left: 2px solid ${color.accentWash}; }
.yh-label { display: block; margin-bottom: 6px; font-weight: 600; }
.yh-hint { display: block; max-width: 62ch; margin-top: 6px; color: ${color.muted}; font-size: 13.5px; }
.yh-error { margin: 6px 0 0; color: ${color.error}; font-size: 14px; font-weight: 600; }
.yh-switch-row { display: flex; align-items: flex-start; gap: 14px; }
.yh-switch-row__text { cursor: pointer; }
.yh-switch-row__text .yh-hint { margin-top: 0; }
.yh-switch { flex: none; position: relative; width: 42px; height: 24px; margin-top: 1px; padding: 0; border: 0; border-radius: 999px; background: ${color.controlOff}; cursor: pointer; }
.yh-switch::after { content: ""; position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 50%; background: ${color.surface}; transition: transform .15s ease; }
.yh-switch[aria-checked="true"] { background: ${color.accentInk}; }
.yh-switch[aria-checked="true"]::after { transform: translateX(18px); }
.yh-switch:disabled { cursor: not-allowed; opacity: .55; }
.yh-choices { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: ${space.m}px; margin: 0; padding: 0; border: 0; }
.yh-choices legend { padding: 0; }
.yh-choice { position: relative; display: block; margin: 0; padding: 14px 16px 14px 44px; border: 1px solid ${color.borderStrong}; border-radius: ${radius.panel}px; cursor: pointer; }
.yh-choice input { position: absolute; top: 17px; left: 16px; width: 16px; height: 16px; accent-color: ${color.accentInk}; }
.yh-choice strong { display: block; }
.yh-choice span { color: ${color.muted}; font-size: 14px; }
.yh-choice:has(input:checked) { border-color: ${color.accentInk}; background: ${color.accentWash}; }
.yh-choice:has(input:focus-visible) { box-shadow: 0 0 0 2px ${color.surface}, 0 0 0 4px ${color.accentInk}; }
.yh-note { display: flex; gap: 10px; margin-top: ${space.l}px; padding: ${space.m}px 14px; border-radius: ${radius.control}px; font-size: 14.5px; }
.yh-note--info { background: ${color.accentWash}; color: ${color.infoText}; }
.yh-note--attention { border: 1px solid ${color.warningBorder}; background: ${color.warningSurface}; color: ${color.warningText}; }
.yh-status { margin: 0 0 ${space.l}px; color: ${color.muted}; font-size: 14px; }
.yh-status[data-dirty="true"] { color: ${color.accentInk}; font-weight: 600; }
@media (max-width: 1100px) {
  .yh-doc { grid-template-columns: minmax(0, 1fr); gap: ${space.xl}px; }
  .yh-index { position: static; }
  .yh-index ol { display: flex; gap: ${space.xs}px; overflow-x: auto; border-left: 0; border-bottom: 2px solid ${color.border}; }
  .yh-index a { margin: 0 0 -2px; border-left: 0; border-bottom: 2px solid transparent; white-space: nowrap; }
  .yh-index a[aria-current="true"] { border-bottom-color: ${color.accentInk}; border-radius: 0; }
  .yh-index__summary, .yh-index__group { display: none; }
}
@media (max-width: 760px) {
  .yh-fields { grid-template-columns: minmax(0, 1fr); }
  .yh-fields > .yh-field { grid-column: 1 / -1 !important; }
  .yh-section { padding: 20px; }
}
@media (prefers-reduced-motion: reduce) {
  .yh-switch::after { transition: none; }
}
`;
