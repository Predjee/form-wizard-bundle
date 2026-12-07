import { listToolbarActionRegistry } from 'sulu-admin-bundle/views';
import { viewRegistry } from 'sulu-admin-bundle/containers';
import ProcessingOverview from './ProcessingOverview';
import RetryFailedMessageToolbarAction from './RetryFailedMessageToolbarAction';

export function registerProcessing() {
  listToolbarActionRegistry.add('yiggle_hive.retry_failed_message', RetryFailedMessageToolbarAction);
  viewRegistry.add('yiggle_hive.processing_overview', ProcessingOverview);
}
