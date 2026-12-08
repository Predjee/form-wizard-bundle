// The section toggle of ADR 017 is retired (ADR 024): settings sections never collapse. The field type stays
// registered and draws nothing, so host metadata that still names it keeps loading.
// @deprecated since 0.6, removed in 2.0.
export default function SectionToggle() {
  return null;
}
