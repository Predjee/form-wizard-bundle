import {
  avatarColors, color, controlHeight, ensureStylesheet, focusRing, font, fontSize, motion, radius, shadow, space,
} from '../../shared/ui';

// Icon tile per palette group: a wash with an icon colour that keeps 3:1 against it.
export const CATEGORY_TONES = {
  basic: { background: color.infoWash, color: color.info },
  choice: { background: color.okWash, color: color.ok },
  price: { background: color.accentWash, color: color.accentInk },
  content: { background: avatarColors[4], color: color.ink },
  advanced: { background: color.sunk, color: color.muted },
};

const lift = `transform ${motion.duration} ${motion.ease}, box-shadow ${motion.duration} ease, background-color ${motion.duration} ease, border-color ${motion.duration} ease`;

// The route of steps, field cards, the add targets, the palette and the panels of the builder: what inline styles
// cannot express. The host admin may reset outlines on native controls, so focus is drawn here.
const BUILDER_CSS = `
.hive-steps-builder { min-width: 0; max-width: 100%; color: ${color.ink}; white-space: normal; font-family: ${font.family}; font-size: 14px; line-height: 1.45; overflow-wrap: break-word; -webkit-font-smoothing: antialiased; }
.hive-steps-builder button:focus-visible, .hive-steps-builder select:focus-visible { outline: ${focusRing.outline}; outline-offset: ${focusRing.offset}; box-shadow: ${focusRing.halo}; }
.hive-builder-card { container: hive-builder / inline-size; border: 1px solid ${color.line}; border-radius: ${radius.card}px; background: ${color.paper}; box-shadow: ${shadow.rest}; }

.hive-route { display: flex; flex-wrap: wrap; align-items: stretch; gap: ${space.m}px; padding: ${space.l}px; border-bottom: 1px solid ${color.line}; border-radius: ${radius.card}px ${radius.card}px 0 0; background: ${color.canvas}; }
.hive-route__steps { display: flex; flex-wrap: wrap; gap: ${space.m}px; min-width: 0; margin: 0; padding: 0; list-style: none; }
.hive-route__item { position: relative; display: flex; min-width: 0; max-width: 100%; }
.hive-route__item + .hive-route__item::before, .hive-route__add::before { content: ""; position: absolute; top: 50%; left: -${space.m}px; width: ${space.m}px; border-top: 2px dashed ${color.lineStrong}; }
.hive-route__add { position: relative; display: flex; }
.hive-route__item[data-drop="step"] .hive-route__step { border-color: ${color.accent}; box-shadow: -4px 0 0 ${color.accent}; }
.hive-route__item[data-drop="field"] .hive-route__step { border-color: ${color.accent}; background: ${color.accentWash}; box-shadow: 0 0 0 3px ${color.halo}; }
.hive-route__step { display: flex; align-items: center; gap: ${space.s}px; min-width: 0; max-width: 260px; min-height: 60px; margin: 0; padding: ${space.s}px 14px ${space.s}px ${space.s}px; border: 1px solid ${color.line}; border-radius: ${radius.field + 2}px; background: ${color.paper}; color: ${color.ink}; font: inherit; text-align: left; cursor: pointer; transition: ${lift}; }
.hive-route__step:hover { border-color: ${color.lineStrong}; transform: translateY(-1px); box-shadow: ${shadow.rest}; }
.hive-route__step[aria-selected="true"] { border-color: ${color.accent}; background: ${color.accentWash}; box-shadow: ${shadow.rest}; }
.hive-route__grip { display: grid; flex: none; place-items: center; color: ${color.faint}; cursor: grab; }
.hive-route__number { display: inline-grid; flex: none; place-items: center; min-width: 30px; height: 30px; padding: 0 6px; box-sizing: border-box; border-radius: ${radius.pill}px; background: ${color.sunk}; color: ${color.ink}; font-size: ${fontSize.small}px; font-weight: 800; font-variant-numeric: tabular-nums; }
.hive-route__step[aria-selected="true"] .hive-route__number { background: ${color.ink}; color: ${color.paper}; }
.hive-route__text { display: flex; flex-direction: column; min-width: 0; }
.hive-route__title { overflow: hidden; font-size: ${fontSize.body}px; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
.hive-route__count { color: ${color.muted}; font-size: ${fontSize.small}px; white-space: nowrap; }
.hive-route__step[aria-selected="true"] .hive-route__count { color: ${color.ink}; }
.hive-route__marks { display: inline-flex; flex: none; gap: ${space.xs}px; align-items: center; }
.hive-route__mark { display: inline-flex; color: ${color.muted}; }
.hive-route__mark--bad { color: ${color.bad}; }

.hive-add { display: flex; align-items: center; justify-content: center; gap: ${space.s}px; box-sizing: border-box; margin: 0; border: 2px dashed ${color.lineStrong}; background: transparent; color: ${color.ink}; font: inherit; font-weight: 700; cursor: pointer; transition: ${lift}; }
.hive-add:hover, .hive-add[aria-expanded="true"] { border-color: ${color.accent}; background: ${color.accentWash}; }
.hive-add__plus { display: grid; flex: none; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: ${color.accent}; color: ${color.ink}; }
.hive-add--step { min-height: 60px; padding: 0 18px 0 12px; border-radius: ${radius.field + 2}px; }
.hive-add--field { width: 100%; min-height: 72px; padding: ${space.m}px; border-radius: ${radius.card - 4}px; font-size: ${fontSize.body}px; }
.hive-add--row { min-height: ${controlHeight.regular}px; padding: 0 14px 0 8px; border-width: 1px; border-radius: ${radius.pill}px; font-size: ${fontSize.small}px; }
.hive-add--row .hive-add__plus { width: 22px; height: 22px; }

.hive-builder-body { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); }
.hive-builder-structure { display: flex; flex-direction: column; gap: ${space.m}px; min-width: 0; padding: ${space.l}px; }
.hive-builder-inspector { min-width: 0; border-left: 1px solid ${color.line}; border-radius: 0 0 ${radius.card}px 0; background: ${color.canvas}; }
/* Sulu's Grid pulls its gutter out with margin-right: -20px; that strip is empty, so clip it instead of scrolling. */
.hive-builder-inspector-inner { position: sticky; top: 0; max-height: calc(100vh - 160px); overflow-x: hidden; overflow-y: auto; }
.hive-builder-inspector label { white-space: normal; }

.hive-step-head { display: flex; align-items: center; gap: ${space.xs}px; border: 1px solid transparent; border-radius: ${radius.card - 4}px; transition: ${lift}; }
.hive-step-head:hover { background: ${color.canvas}; }
.hive-step-head[data-selected] { border-color: ${color.waitLine}; background: ${color.accentWash}; }
.hive-step-head__button { display: flex; flex: 1 1 auto; flex-direction: column; align-items: flex-start; gap: 2px; min-width: 0; padding: ${space.m}px 14px; border: 0; border-radius: ${radius.card - 4}px; background: transparent; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.hive-step-head__eyebrow { color: ${color.muted}; font-size: ${fontSize.small}px; }
.hive-step-head[data-selected] .hive-step-head__eyebrow, .hive-step-head[data-selected] .hive-step-head__hint { color: ${color.ink}; }
.hive-step-head__title { max-width: 100%; overflow: hidden; font-size: ${fontSize.title}px; font-weight: 800; letter-spacing: -.01em; text-overflow: ellipsis; white-space: nowrap; }
.hive-step-head__hint { display: inline-flex; gap: 6px; align-items: center; color: ${color.muted}; font-size: ${fontSize.small}px; }
.hive-builder-actions { display: flex; flex: none; gap: 2px; align-items: center; padding-right: ${space.xs}px; }

.hive-builder-fields { display: flex; flex-direction: column; gap: ${space.m}px; }
.hive-builder-heading { margin: ${space.xs}px 0 0; color: ${color.muted}; font-size: ${fontSize.small}px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
.hive-fields { display: flex; flex-direction: column; gap: ${space.s}px; margin: 0; padding: 0; list-style: none; }
.hive-field { min-width: 0; border: 1px solid ${color.line}; border-radius: ${radius.card - 4}px; background: ${color.paper}; transition: ${lift}; }
.hive-field:hover { border-color: ${color.lineStrong}; box-shadow: ${shadow.rest}; }
.hive-field[data-selected] { border-color: ${color.accent}; box-shadow: 0 0 0 3px ${color.accentWash}; }
.hive-field[data-drop] { box-shadow: 0 -3px 0 ${color.accent}; }
.hive-field__row { display: flex; align-items: center; gap: ${space.xs}px; min-width: 0; min-height: 56px; padding-left: ${space.s}px; }
.hive-field__grip { display: grid; flex: none; place-items: center; color: ${color.faint}; cursor: grab; }
.hive-field__button { display: flex; flex: 1 1 auto; gap: ${space.m}px; align-items: center; min-width: 0; padding: 10px ${space.s}px; border: 0; border-radius: ${radius.field}px; background: transparent; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.hive-field__tile { display: grid; flex: none; place-items: center; width: 36px; height: 36px; border-radius: ${radius.field - 2}px; }
.hive-field__text { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.hive-field__label { display: -webkit-box; overflow: hidden; font-size: ${fontSize.body}px; font-weight: 700; line-height: 1.3; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; overflow-wrap: anywhere; }
.hive-field__type { color: ${color.muted}; font-size: ${fontSize.small}px; }
.hive-field__badges { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-top: ${space.xs}px; }
.hive-field__badges .yh-badge { white-space: normal; }
.hive-field__toolbar { display: flex; flex-wrap: wrap; gap: ${space.xs}px ${space.l}px; align-items: center; padding: 0 ${space.m}px 10px 56px; }
.hive-field--row { border-radius: ${radius.field}px; }
.hive-field--row .hive-field__row { min-height: 48px; }
.hive-field--row .hive-field__tile { width: 30px; height: 30px; }
.hive-field--row .hive-field__toolbar { padding-left: ${space.xl}px; }

.hive-group { display: flex; flex-direction: column; gap: ${space.s}px; margin: 0 ${space.m}px ${space.m}px 56px; padding: ${space.m}px; border-radius: ${radius.field}px; background: ${color.sunk}; }
.hive-group__heading { margin: 0; color: ${color.ink}; font-size: ${fontSize.small}px; font-weight: 700; }
.hive-group__empty { margin: 0; color: ${color.ink}; font-size: ${fontSize.small}px; }
.hive-group .hive-fields { gap: 6px; }
.hive-group .hive-add--row { align-self: flex-start; }

.hive-palette { display: flex; flex-direction: column; gap: 14px; padding: ${space.l}px; border: 1px solid ${color.line}; border-radius: ${radius.card}px; background: ${color.paper}; box-shadow: ${shadow.lifted}; animation: hive-palette-in 240ms ${motion.ease}; }
.hive-palette__group { display: flex; flex-direction: column; gap: ${space.s}px; }
.hive-palette__heading { margin: 0; color: ${color.muted}; font-size: ${fontSize.small}px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
.hive-palette__grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(170px, 100%), 1fr)); gap: ${space.s}px; margin: 0; padding: 0; list-style: none; }
.hive-palette__type { display: flex; gap: 10px; align-items: center; width: 100%; min-height: 48px; margin: 0; padding: 6px 10px 6px 6px; border: 1px solid ${color.line}; border-radius: ${radius.field}px; background: ${color.paper}; color: ${color.ink}; font: inherit; font-weight: 600; text-align: left; cursor: pointer; transition: ${lift}; }
.hive-palette__type:hover { border-color: ${color.ink}; transform: translateY(-1px); box-shadow: ${shadow.rest}; }
.hive-palette__type .hive-field__tile { width: 34px; height: 34px; }
.hive-palette__title { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.hive-palette__empty { margin: 0; padding: ${space.m}px 0; color: ${color.muted}; text-align: center; }
.hive-palette--row { padding: 14px; box-shadow: ${shadow.rest}; }
@keyframes hive-palette-in { from { opacity: 0; transform: translateY(-6px) scale(.98); } }

.hive-settings { padding: ${space.s}px ${space.l}px ${space.l}px; }
.hive-settings__back { margin: 0 0 ${space.s}px -${space.s}px; }
.hive-settings__type { display: flex; gap: ${space.m}px; align-items: center; margin: 0 0 ${space.l}px; }
.hive-settings__type-text { display: flex; flex-direction: column; min-width: 0; margin: 0; }
.hive-settings__type-name { font-size: ${fontSize.body}px; font-weight: 700; }
.hive-settings__type-hint { color: ${color.muted}; font-size: ${fontSize.small}px; }
.hive-settings__group { margin: 0 0 ${space.s}px; padding: ${space.l}px 0 0; border-top: 1px solid ${color.line}; }
.hive-settings .yh-note { margin: 0 0 ${space.l}px; }


@container hive-builder (max-width: 879px) {
  .hive-builder-body { grid-template-columns: minmax(0, 1fr); }
  .hive-builder-inspector { border-top: 1px solid ${color.line}; border-left: 0; border-radius: 0 0 ${radius.card}px ${radius.card}px; }
  .hive-builder-inspector-inner { position: static; max-height: none; }
}
@container hive-builder (max-width: 560px) {
  .hive-route__step { max-width: 100%; }
  .hive-route__item, .hive-route__add { flex: 1 1 100%; }
  .hive-route__item + .hive-route__item::before, .hive-route__add::before { display: none; }
  .hive-group { margin-left: ${space.m}px; }
  .hive-field__toolbar { padding-left: ${space.m}px; }
  .hive-builder-structure { padding: ${space.m}px; }
  .hive-step-head { flex-wrap: wrap; }
  .hive-step-head__button { flex-basis: 100%; }
  .hive-step-head .hive-builder-actions { padding: 0 ${space.s}px ${space.s}px; }
  .hive-field__row { padding-left: ${space.xs}px; }
  .hive-field__button { gap: ${space.s}px; padding-inline: ${space.xs}px; }
  .hive-field .hive-builder-actions { flex-direction: column; gap: 0; }
}
@media (prefers-reduced-motion: reduce) {
  .hive-route__step, .hive-add, .hive-field, .hive-step-head, .hive-palette__type { transition: none; }
  .hive-route__step:hover, .hive-palette__type:hover { transform: none; }
  .hive-palette { animation: none; }
}
`;

export function ensureBuilderStyles() {
  ensureStylesheet('hive-builder-styles', BUILDER_CSS);
}
