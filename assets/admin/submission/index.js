import { viewRegistry } from 'sulu-admin-bundle/containers';
import InboxView from './inbox/InboxView';

export function registerSubmission() {
  viewRegistry.add('yiggle_hive.inbox', InboxView);
}
