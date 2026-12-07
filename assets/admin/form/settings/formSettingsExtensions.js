// The form *Settings* tab in the browser (ADR 024): summary formulas that say the same sentences as the sections'
// FormSettingsSummaryInterface in PHP, and consequence notes. Free of React and Sulu so node tests cover it.

const isEmptyLink = (link) => link === null || typeof link !== 'object'
  || Object.values(link).every((value) => value === null || value === undefined || value === '');

const PRIVACY = 'form.privacy';

/** Months a retention choice keeps answers; `0` is forever, `null` when the site default is not known. */
export function retentionMonths(choice, siteMonths) {
  if (choice === null || choice === undefined || choice === '' || choice === 'default') {
    return Number.isInteger(siteMonths) ? siteMonths : null;
  }
  const months = Number(choice);

  return Number.isInteger(months) ? months : null;
}

/** FormAfterSendingSection::summary(). The link only counts while the redirect switch is on; saving drops it otherwise. */
export function afterSendingSummary(data) {
  return {
    key: 'yiggle_hive.form.settings.after_sending.summary',
    parameters: {
      ending: data.redirectAfterSending === true && !isEmptyLink(data.successLink ?? null) ? 'redirect' : 'message',
      overview: data.showSummary === true ? 'yes' : 'no',
    },
  };
}

/** FormPrivacySection::summary(); the site's default period comes from the server's sentence. */
export function privacySummary(data, server) {
  const siteMonths = server?.parameters?.siteMonths;
  const months = retentionMonths(data.retentionMonths, siteMonths);
  if (months === null) {
    return null;
  }

  return {
    key: 'yiggle_hive.form.settings.privacy.summary',
    parameters: {
      retention: months === 0 ? 'forever' : 'months',
      months,
      captcha: data.captchaEnabled === true ? 'on' : 'off',
      siteMonths: Number.isInteger(siteMonths) ? siteMonths : 0,
    },
  };
}

/** FormAdvancedSection::summary(). */
export function advancedSummary(data) {
  const label = typeof data.submitLabel === 'string' ? data.submitLabel.trim() : '';

  return {
    key: 'yiggle_hive.form.settings.advanced.summary',
    parameters: {
      variant: String(data.renderVariant ?? ''),
      button: label === '' ? 'standard' : 'own',
      label,
    },
  };
}

/** A closing date that has already passed closes the form at once. */
export function registeringNotes(data, now) {
  if (data.closeOnDate !== true || typeof data.openUntil !== 'string' || data.openUntil === '') {
    return {};
  }
  const closes = new Date(data.openUntil);
  if (Number.isNaN(closes.getTime()) || closes > now) {
    return {};
  }

  return { openUntil: { tone: 'attention', key: 'yiggle_hive.form.settings.registering.closing_passed' } };
}

/** Keeping answers forever, chosen or through the site default, leaves deleting personal data to the editor. */
export function privacyNotes(data) {
  const siteMonths = data._summaries?.[PRIVACY]?.parameters?.siteMonths;
  if (retentionMonths(data.retentionMonths, siteMonths) !== 0) {
    return {};
  }

  return { retentionMonths: { tone: 'attention', key: 'yiggle_hive.form.settings.privacy.never_delete' } };
}

/** `{ taken, max }` for the places line under the maximum: the typed maximum, otherwise none to show. */
export function placesLine(taken, max) {
  const limit = typeof max === 'string' && max.trim() !== '' ? Number(max) : max;
  if (!Number.isInteger(taken) || !Number.isInteger(limit) || limit < 1) {
    return null;
  }

  return { taken, max: limit };
}

export const FORM_SETTINGS_EXTENSIONS = {
  'form.registering': { notes: registeringNotes },
  'form.after_sending': { summary: afterSendingSummary },
  [PRIVACY]: { summary: privacySummary, notes: privacyNotes },
  'form.advanced': { summary: advancedSummary },
};
