import { blockPreviewTransformerRegistry, fieldRegistry } from 'sulu-admin-bundle/containers';
import ConditionBlockPreviewTransformer from './ConditionBlockPreviewTransformer';
import ConditionBuilder from './ConditionBuilder';
import UuidField from './UuidField';

export function registerForm() {
  fieldRegistry.add('fw_condition', ConditionBuilder);
  fieldRegistry.add('fw_uuid', UuidField);
  blockPreviewTransformerRegistry.add('fw_condition', new ConditionBlockPreviewTransformer(), 2048);
}
