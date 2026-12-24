// Pure role → action matrix. Safe to import from client components (no DB / container).

export type WorkspaceRole = 'owner' | 'admin' | 'member' | 'viewer';

export type WorkspaceAction =
  | 'create_post'
  | 'edit_post'
  | 'delete_post'
  | 'connect_account'
  | 'invite_member'
  | 'remove_member'
  | 'change_role'
  | 'manage_billing'
  | 'delete_workspace'
  | 'edit_settings';

const PERMISSIONS: Record<WorkspaceRole, Set<WorkspaceAction>> = {
  owner: new Set([
    'create_post',
    'edit_post',
    'delete_post',
    'connect_account',
    'invite_member',
    'remove_member',
    'change_role',
    'manage_billing',
    'delete_workspace',
    'edit_settings',
  ]),
  admin: new Set([
    'create_post',
    'edit_post',
    'delete_post',
    'connect_account',
    'invite_member',
    'remove_member',
    'change_role',
    'edit_settings',
  ]),
  member: new Set(['create_post', 'edit_post', 'delete_post', 'connect_account']),
  viewer: new Set([]), // read-only
};

export function can(role: WorkspaceRole, action: WorkspaceAction): boolean {
  return PERMISSIONS[role].has(action);
}

export const ROLE_LABEL: Record<WorkspaceRole, string> = {
  owner: 'Owner',
  admin: 'Admin',
  member: 'Member',
  viewer: 'Viewer',
};

/** One-line description of what a role can do, shown next to role pickers. */
export const ROLE_HELP: Record<WorkspaceRole, string> = {
  owner: 'Everything, including the card and deleting the workspace.',
  admin: "Manages team, settings, API keys and webhooks. Sees billing, can't change the card.",
  member: 'Creates and schedules posts, connects accounts, uses templates and the assistant.',
  viewer: 'Read-only calendar, posts and analytics.',
};
