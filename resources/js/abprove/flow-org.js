import { $ } from './flow-dom';
import { initStructure } from './org/structure';
import { initActivity } from './org/activity';
import { remoteQuery } from '../admin/remote-table';

/** Activity history: its first page is requested during page load, in parallel with the workspace. */
export function prefetchOrganization(c) {
    const root = $('[data-activity-root]');
    if (root) c.api.prefetch('/data/activities?' + remoteQuery(root));
}

/** Super HC organization pages: master data with head/staff mutation wizards, and the activity history. */
export function initOrganization(c, s) {
    if ($('[data-flow-organization]')) initStructure(c, s);
    if ($('[data-activity-root]')) initActivity(s);
}
