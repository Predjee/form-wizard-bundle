import { fieldRegistry } from 'sulu-admin-bundle/containers';
import ViewLinkField from './ViewLinkField';

export function registerCommerce() {
  fieldRegistry.add('fw_view_link', ViewLinkField);
}
