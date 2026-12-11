import { ensureStylesheet } from './stylesheet';
import { avatarColors, color, controlHeight, focusRing, font, fontSize, motion, radius, shadow, space } from './tokens';

const STYLESHEET_ID = 'yh-ui-styles';

const lift = `transform ${motion.duration} ${motion.ease}, box-shadow ${motion.duration} ease, background-color ${motion.duration} ease, border-color ${motion.duration} ease, color ${motion.duration} ease`;

// Hover, focus, motion and narrow screens of the base components: what inline styles cannot express.
export const UI_CSS = `
.yh-btn, .yh-chip, .yh-token__remove, .yh-switch, .yh-search__input, .yh-input, .yh-select__control, .yh-pill { font-family: ${font.family}; -webkit-font-smoothing: antialiased; }
.yh-btn:focus-visible, .yh-chip:focus-visible, .yh-token__remove:focus-visible, .yh-switch:focus-visible, .yh-popover:focus-visible, .yh-copy__button:focus-visible { outline: ${focusRing.outline}; outline-offset: ${focusRing.offset}; box-shadow: ${focusRing.halo}; }
.yh-icon { flex: none; }

.yh-btn { display: inline-flex; align-items: center; justify-content: center; gap: ${space.s}px; min-height: ${controlHeight.regular}px; margin: 0; padding: 0 18px; border: 1px solid ${color.lineStrong}; border-radius: ${radius.pill}px; background: ${color.paper}; color: ${color.ink}; font-size: ${fontSize.body}px; font-weight: 600; line-height: 1.2; white-space: nowrap; text-decoration: none; cursor: pointer; transition: ${lift}; }
.yh-btn:hover:not(:disabled) { transform: translateY(-1px); box-shadow: ${shadow.rest}; }
.yh-btn:active:not(:disabled) { transform: translateY(0); box-shadow: none; }
.yh-btn:disabled { cursor: not-allowed; opacity: .5; }
.yh-btn--primary { border-color: ${color.ink}; background: ${color.ink}; color: ${color.paper}; }
.yh-btn--accent { border-color: ${color.accent}; background: ${color.accent}; color: ${color.ink}; }
.yh-btn--ghost { border-color: transparent; background: transparent; }
.yh-btn--ghost:hover:not(:disabled) { background: ${color.sunk}; box-shadow: none; }
.yh-btn--small { gap: 6px; min-height: ${controlHeight.small}px; padding: 0 ${space.m}px; font-size: ${fontSize.small}px; }
.yh-btn--icon { width: ${controlHeight.regular}px; padding: 0; }
.yh-btn--icon.yh-btn--small { width: ${controlHeight.small}px; }

.yh-chips { display: flex; flex-wrap: wrap; gap: ${space.s}px; }
.yh-chip { display: inline-flex; align-items: center; gap: ${space.s}px; min-height: ${controlHeight.regular}px; margin: 0; padding: 0 16px; border: 1px solid ${color.line}; border-radius: ${radius.pill}px; background: ${color.paper}; color: ${color.muted}; font-size: ${fontSize.body}px; font-weight: 600; cursor: pointer; transition: ${lift}; }
.yh-chip:hover { border-color: ${color.lineStrong}; color: ${color.ink}; }
.yh-chip[aria-pressed="true"] { border-color: ${color.ink}; background: ${color.ink}; color: ${color.paper}; }
.yh-chip__count { display: inline-grid; place-items: center; min-width: 24px; height: 24px; margin-right: -${space.s}px; padding: 0 7px; border-radius: ${radius.pill}px; background: ${color.sunk}; color: ${color.ink}; font-size: ${fontSize.small}px; font-weight: 700; font-variant-numeric: tabular-nums; }
.yh-chip[aria-pressed="true"] .yh-chip__count { background: ${color.accent}; color: ${color.ink}; }

.yh-tokens { display: flex; flex-wrap: wrap; gap: ${space.s}px; margin: 0; padding: 0; list-style: none; }
.yh-token { display: inline-flex; align-items: center; gap: ${space.xs}px; min-height: ${controlHeight.small}px; padding: 0 ${space.xs}px 0 ${space.m}px; border-radius: ${radius.pill}px; background: ${color.accentWash}; color: ${color.accentInk}; font-family: ${font.family}; font-size: ${fontSize.small}px; font-weight: 600; }
.yh-token__remove { display: grid; place-items: center; width: 24px; height: 24px; margin: 0; padding: 0; border: 0; border-radius: 50%; background: transparent; color: inherit; cursor: pointer; transition: ${lift}; }
.yh-token__remove:hover { background: ${color.paper}; }

.yh-popover-anchor { position: relative; display: inline-block; }
.yh-popover { position: absolute; z-index: 20; top: calc(100% + ${space.s}px); left: 0; width: 320px; max-width: calc(100vw - ${2 * space.l}px); padding: 18px; border: 1px solid ${color.line}; border-radius: ${radius.card}px; background: ${color.paper}; box-shadow: ${shadow.lifted}; color: ${color.ink}; font-family: ${font.family}; font-size: ${fontSize.body}px; transform-origin: top left; animation: yh-pop 280ms ${motion.ease}; }
.yh-popover--end { left: auto; right: 0; transform-origin: top right; }
.yh-popover__title { margin: 0 0 ${space.m}px; color: ${color.muted}; font-size: ${fontSize.small}px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
@keyframes yh-spin { to { transform: rotate(360deg); } }
.yh-btn--loading { cursor: progress; }
.yh-btn__spinner { flex: none; width: 16px; height: 16px; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: yh-spin 700ms linear infinite; }
.yh-label { display: block; margin-bottom: 6px; font-weight: 600; }
@keyframes yh-pop { from { opacity: 0; transform: scale(.94) translateY(-4px); } }

.yh-search { position: relative; display: block; }
.yh-search > .yh-icon { position: absolute; top: 50%; left: 14px; color: ${color.faint}; transform: translateY(-50%); pointer-events: none; }
.yh-search__input { box-sizing: border-box; width: 100%; min-height: 44px; margin: 0; padding: 0 44px 0 42px; border: 1px solid ${color.lineStrong}; border-radius: ${radius.pill}px; background: ${color.canvas}; color: ${color.ink}; font-size: ${fontSize.body}px; transition: background-color ${motion.duration} ease, border-color ${motion.duration} ease; }
.yh-search__input::placeholder { color: ${color.muted}; }
.yh-search__input::-webkit-search-cancel-button { display: none; }
.yh-search__input:focus { border-color: ${color.ink}; background: ${color.paper}; outline: none; box-shadow: ${focusRing.halo}; }
.yh-search .yh-btn { position: absolute; top: 50%; right: 6px; transform: translateY(-50%); }
.yh-search .yh-btn:hover:not(:disabled) { transform: translateY(-50%); }

.yh-copy { display: inline-flex; align-items: center; gap: 6px; padding: 2px 4px 2px 10px; border: 1px dashed ${color.lineStrong}; border-radius: ${radius.pill}px; color: ${color.ink}; font-family: ${font.mono}; font-size: ${fontSize.small}px; font-weight: 600; letter-spacing: .04em; line-height: 1.6; }
.yh-copy__button { display: grid; place-items: center; width: 24px; height: 24px; margin: 0; padding: 0; border: 0; border-radius: 50%; background: transparent; color: ${color.muted}; cursor: pointer; transition: ${lift}; }
.yh-copy__button:hover { background: ${color.sunk}; color: ${color.ink}; }

.yh-menu { display: grid; gap: 2px; max-height: min(360px, 60vh); margin: -${space.s}px; padding: 4px; overflow-y: auto; }
.yh-menu .yh-btn { justify-content: flex-start; width: 100%; padding-block: ${space.s}px; border-radius: ${radius.field}px; white-space: normal; text-align: left; }
.yh-menu__group { margin: ${space.s}px ${space.s}px 2px; color: ${color.muted}; font-family: ${font.family}; font-size: ${fontSize.small}px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
.yh-menu__group:first-child { margin-top: ${space.xs}px; }
.yh-popover--menu { width: 260px; padding: ${space.s + 4}px; }

.yh-card { padding: ${space.l}px; border: 1px solid ${color.line}; border-radius: ${radius.card}px; background: ${color.paper}; box-shadow: ${shadow.rest}; color: ${color.ink}; }
.yh-empty { display: flex; flex-direction: column; align-items: center; gap: ${space.s}px; margin: 0; padding: ${space.xl}px ${space.l}px; color: ${color.muted}; font-family: ${font.family}; font-size: ${fontSize.body}px; text-align: center; }
.yh-empty__title { margin: 0; color: ${color.ink}; font-size: ${fontSize.body}px; font-weight: 700; }
.yh-empty__text { max-width: 360px; margin: 0; }
.yh-empty__action { margin-top: ${space.s}px; }
.yh-block { padding: 18px; border-radius: ${radius.card - 4}px; background: ${color.sunk}; color: ${color.ink}; }
.yh-block__title { display: flex; align-items: center; gap: ${space.s}px; margin: 0 0 ${space.m}px; color: ${color.ink}; font-size: ${fontSize.small}px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
.yh-block__title .yh-icon { color: ${color.accent}; }
.yh-block__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: ${space.s}px; margin: 0 0 ${space.m}px; }
.yh-block__head .yh-block__title { margin: 0; }
.yh-block--wide { grid-column: 1 / -1; }

.yh-avatar { display: inline-grid; flex: none; place-items: center; width: 40px; height: 40px; border-radius: 50%; color: ${color.ink}; font-family: ${font.family}; font-size: 14px; font-weight: 700; line-height: 1; }
.yh-avatar--small { width: 32px; height: 32px; font-size: 12px; }
${avatarColors.map((background, index) => `.yh-avatar--tone-${index} { background: ${background}; }`).join('\n')}

.yh-badge { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: ${radius.pill}px; font-family: ${font.family}; font-size: ${fontSize.small}px; font-weight: 600; line-height: 1.4; white-space: nowrap; }
.yh-badge::before { content: ""; flex: none; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.yh-badge--icon::before { content: none; }
.yh-badge--neutral { background: ${color.sunk}; color: ${color.ink}; }
.yh-badge--accent { background: ${color.accentWash}; color: ${color.accentInk}; }
.yh-badge--warning { background: ${color.waitWash}; color: ${color.wait}; }
.yh-badge--success { background: ${color.okWash}; color: ${color.ok}; }
.yh-badge--danger { background: ${color.badWash}; color: ${color.bad}; }
.yh-badge--info { background: ${color.infoWash}; color: ${color.info}; }

.yh-switch { flex: none; position: relative; width: 44px; height: 26px; margin-top: 1px; padding: 0; border: 0; border-radius: ${radius.pill}px; background: ${color.muted}; cursor: pointer; transition: background-color ${motion.duration} ease; }
.yh-switch::after { content: ""; position: absolute; top: 3px; left: 3px; width: 20px; height: 20px; border-radius: 50%; background: ${color.paper}; box-shadow: ${shadow.rest}; transition: transform ${motion.duration} ${motion.ease}; }
.yh-switch[aria-checked="true"] { background: ${color.ink}; }
.yh-switch[aria-checked="true"]::after { transform: translateX(18px); }
.yh-switch:disabled { cursor: not-allowed; opacity: .55; }

.yh-input, .yh-select__control { box-sizing: border-box; width: 100%; min-height: ${controlHeight.regular}px; margin: 0; padding: 0 14px; border: 1px solid ${color.lineStrong}; border-radius: ${radius.field}px; background: ${color.paper}; color: ${color.ink}; font-size: ${fontSize.body}px; transition: border-color ${motion.duration} ease, box-shadow ${motion.duration} ease; }
.yh-input::placeholder { color: ${color.muted}; }
.yh-input:hover:not(:disabled), .yh-select__control:hover:not(:disabled) { border-color: ${color.muted}; }
.yh-input:focus, .yh-select__control:focus { border-color: ${color.ink}; outline: none; box-shadow: ${focusRing.halo}; }
.yh-input[aria-invalid="true"], .yh-select__control[aria-invalid="true"] { border-color: ${color.bad}; }
.yh-input:disabled, .yh-select__control:disabled { background: ${color.sunk}; cursor: not-allowed; }
.yh-input--pill { min-height: ${controlHeight.small + 2}px; border-radius: ${radius.pill}px; font-weight: 600; }

.yh-select { position: relative; display: inline-flex; align-items: center; width: 100%; max-width: 100%; vertical-align: middle; }
.yh-select__control { padding-right: 40px; appearance: none; text-overflow: ellipsis; cursor: pointer; }
.yh-select > .yh-icon { position: absolute; right: 14px; color: ${color.muted}; pointer-events: none; }
.yh-select--pill { width: auto; }
.yh-select--pill .yh-select__control { field-sizing: content; min-width: 7em; min-height: ${controlHeight.small + 2}px; padding: 0 34px 0 14px; border-radius: ${radius.pill}px; font-weight: 600; }
.yh-select--pill > .yh-icon { right: 12px; }

.yh-money { position: relative; display: flex; align-items: center; }
.yh-money__symbol { position: absolute; left: 14px; color: ${color.muted}; pointer-events: none; }
.yh-money__input { padding-left: 34px; font-variant-numeric: tabular-nums; }
.yh-money--after .yh-money__symbol { right: 14px; left: auto; }
.yh-money--after .yh-money__input { padding-right: 34px; padding-left: 14px; }

.yh-toggle-row { display: flex; align-items: center; justify-content: space-between; gap: ${space.m}px; min-height: ${controlHeight.regular}px; padding: 10px 14px; border-radius: ${radius.field}px; background: ${color.sunk}; color: ${color.ink}; }
.yh-toggle-row__label { font-weight: 600; cursor: pointer; }
.yh-toggle-row .yh-switch { margin-top: 0; }

.yh-pills { display: flex; flex-wrap: wrap; gap: 6px; min-width: 0; margin: 0; padding: 0; border: 0; }
.yh-pills__legend { margin-bottom: ${space.s}px; padding: 0; font-weight: 600; }
.yh-pill { position: relative; display: inline-flex; }
.yh-pill input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
.yh-pill span { display: inline-flex; align-items: center; gap: 6px; min-height: ${controlHeight.small}px; padding: 0 14px; border: 1px solid ${color.lineStrong}; border-radius: ${radius.pill}px; background: ${color.paper}; color: ${color.ink}; font-size: 14px; font-weight: 600; transition: ${lift}; }
.yh-pill:hover span { border-color: ${color.ink}; }
.yh-pill input:checked + span { border-color: ${color.ink}; background: ${color.ink}; color: ${color.paper}; }
.yh-pill input[type="checkbox"]:checked + span::before { content: "✓"; color: ${color.accent}; font-weight: 800; }
.yh-pill input:focus-visible + span { outline: ${focusRing.outline}; outline-offset: ${focusRing.offset}; box-shadow: ${focusRing.halo}; }
.yh-pill input:disabled { cursor: not-allowed; }
.yh-pill input:disabled + span { opacity: .5; }

.yh-choices { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin: 0; padding: 0; border: 0; }
.yh-choices legend { padding: 0; }
.yh-choice { position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 6px; margin: 0; padding: 18px 20px 20px; border: 1.5px solid ${color.line}; border-radius: ${radius.card}px; background: ${color.paper}; cursor: pointer; transition: ${lift}; }
.yh-choice:hover { border-color: ${color.lineStrong}; transform: translateY(-1px); box-shadow: ${shadow.rest}; }
.yh-choice input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
.yh-choice__icon { display: grid; place-items: center; width: 40px; height: 40px; margin-bottom: 6px; border-radius: ${radius.field}px; background: ${color.sunk}; color: ${color.ink}; transition: ${lift}; }
.yh-choice__check { position: absolute; top: 16px; right: 16px; display: grid; place-items: center; width: 22px; height: 22px; border: 1.5px solid ${color.lineStrong}; border-radius: 50%; background: ${color.paper}; color: transparent; transition: ${lift}; }
.yh-choice__label { display: block; padding-right: 28px; font-size: ${fontSize.body}px; }
.yh-choice__help { color: ${color.muted}; font-size: 14px; line-height: 1.45; }
.yh-choice:has(input:checked) { border-color: ${color.accent}; background: ${color.accentWash}; box-shadow: 0 0 0 1px ${color.accent}; }
.yh-choice:has(input:checked) .yh-choice__icon { background: ${color.accent}; }
.yh-choice:has(input:checked) .yh-choice__check { border-color: ${color.ink}; background: ${color.ink}; color: ${color.paper}; }
.yh-choice:has(input:checked) .yh-choice__help { color: ${color.ink}; }
.yh-choice:has(input:focus-visible) { outline: ${focusRing.outline}; outline-offset: ${focusRing.offset}; box-shadow: ${focusRing.halo}; }
.yh-choice:has(input:disabled) { cursor: not-allowed; opacity: .6; transform: none; box-shadow: none; }

.yh-note { display: flex; gap: 10px; margin-top: 16px; padding: ${space.m}px 16px; border-radius: ${radius.field}px; font-size: 14.5px; }
.yh-note--info { background: ${color.infoWash}; color: ${color.info}; }
.yh-note--attention { border: 1px solid ${color.waitLine}; background: ${color.waitWash}; color: ${color.wait}; }

@media (max-width: 480px) {
  .yh-popover, .yh-popover--end { position: fixed; top: auto; right: 16px; bottom: 16px; left: 16px; width: auto; max-width: none; max-height: 70vh; overflow: auto; transform-origin: bottom center; }
}
@media (prefers-reduced-motion: reduce) {
  .yh-btn, .yh-chip, .yh-token__remove, .yh-switch, .yh-switch::after, .yh-choice, .yh-choice__icon, .yh-choice__check, .yh-search__input, .yh-copy__button, .yh-input, .yh-select__control, .yh-pill span { transition: none; }
  .yh-btn:hover:not(:disabled), .yh-choice:hover { transform: none; }
  .yh-popover { animation: none; }
  .yh-btn__spinner { animation-duration: 2s; }
}
`;

/** Adds the stylesheet once per page, before the first component paints, wherever the components are used. */
export function ensureUiStyles() {
  ensureStylesheet(STYLESHEET_ID, UI_CSS);
}
