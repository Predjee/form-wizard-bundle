import { blockPreviewTransformerRegistry, fieldRegistry, viewRegistry } from 'sulu-admin-bundle/containers';
import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import StepsBuilder from './builder/StepsBuilder';
import ConditionBlockPreviewTransformer from './ConditionBlockPreviewTransformer';
import ConditionBuilder from './ConditionBuilder';
import FormPreviewToolbarAction from './FormPreviewToolbarAction';
import MoneySetting from './builder/MoneySetting';
import OptionCapacityField from './builder/OptionCapacityField';
import { MONEY_SETTING, SWITCH_SETTING } from './builder/settingsGroups';
import SwitchSetting from './builder/SwitchSetting';
import FormOverview from './overview/FormOverview';
import settingsSectionRegistry from '../shared/settings/settingsSectionRegistry';
import { FORM_SETTINGS_EXTENSIONS } from './settings/formSettingsExtensions';
import PlacesLine from './settings/PlacesLine';
import UuidField from './UuidField';

export function registerForm() {
  fieldRegistry.add('hive_condition', ConditionBuilder);
  fieldRegistry.add('hive_uuid', UuidField);
  fieldRegistry.add('hive_option_capacity', OptionCapacityField);
  fieldRegistry.add('hive_steps_builder', StepsBuilder);
  fieldRegistry.add(SWITCH_SETTING, SwitchSetting);
  fieldRegistry.add(MONEY_SETTING, MoneySetting);
  viewRegistry.add('yiggle_hive.form_overview', FormOverview);
  formToolbarActionRegistry.add('yiggle_hive.form_preview', FormPreviewToolbarAction);
  blockPreviewTransformerRegistry.add('hive_condition', new ConditionBlockPreviewTransformer(), 2048);
  Object.entries(FORM_SETTINGS_EXTENSIONS).forEach(([sectionKey, extension]) => {
    settingsSectionRegistry.add(sectionKey, sectionKey === 'form.registering'
      ? { ...extension, addons: { maxRegistrations: PlacesLine } }
      : extension);
  });
}
