'use client';

import { ReactNode, createContext, useContext, useEffect, useState } from 'react';

import type { Workspace } from '@/lib/api/contracts';

// ============================================
// CONTEXT DEFINITION
// ============================================

interface WorkspaceContextValue {
  activeWorkspace: Workspace | null;
  setActiveWorkspace: (workspace: Workspace | null) => void;
  userWorkspaces: Workspace[];
  setUserWorkspaces: (workspaces: Workspace[]) => void;
  isLoading: boolean;
  isSwitching: boolean;
  setIsSwitching: (isSwitching: boolean) => void;
}

const WorkspaceContext = createContext<WorkspaceContextValue | undefined>(undefined);

// ============================================
// PROVIDER COMPONENT
// ============================================

interface WorkspaceProviderProps {
  children: ReactNode;
  initialWorkspaces?: Workspace[];
  initialActiveWorkspace?: Workspace | null;
}

/**
 * WorkspaceProvider - Manages active workspace state and persistence
 *
 * Features:
 * - Persists active workspace ID to localStorage
 * - Automatically restores workspace on mount
 * - Provides workspace switching functionality
 * - Manages loading states
 * - Accepts server-side initial data for hydration
 *
 * @example
 * ```tsx
 * // Server Component (layout.tsx)
 * const workspaces = await getUserWorkspaces(userId);
 * const defaultWorkspace = await getDefaultWorkspace(userId);
 *
 * <WorkspaceProvider
 *   initialWorkspaces={workspaces}
 *   initialActiveWorkspace={defaultWorkspace}
 * >
 *   <App />
 * </WorkspaceProvider>
 *
 * // Use in client components
 * const { activeWorkspace, setActiveWorkspace } = useWorkspace();
 * ```
 */
export function WorkspaceProvider({
  children,
  initialWorkspaces = [],
  initialActiveWorkspace = null,
}: WorkspaceProviderProps) {
  const [activeWorkspace, setActiveWorkspaceState] = useState<Workspace | null>(
    initialActiveWorkspace
  );
  const [userWorkspaces, setUserWorkspaces] = useState<Workspace[]>(initialWorkspaces);
  const [isLoading, setIsLoading] = useState(false);
  const [isSwitching, setIsSwitching] = useState(false);

  // The server already resolved the active workspace from the `activeWorkspaceId` cookie and
  // rendered the whole page for it, so it is the source of truth. We only mirror it into
  // localStorage and the cookie; picking a different one here would show one workspace's name
  // beside another workspace's data until the next navigation.
  const initialActiveId = initialActiveWorkspace?.id ?? null;
  useEffect(() => {
    if (!initialActiveId) {
      setIsLoading(false);
      return;
    }
    try {
      localStorage.setItem('activeWorkspaceId', initialActiveId);
      document.cookie = `activeWorkspaceId=${initialActiveId}; path=/; max-age=${60 * 60 * 24 * 365}; SameSite=Lax`;
    } catch (error) {
      console.error('Failed to persist the active workspace:', error);
    } finally {
      setIsLoading(false);
    }
  }, [initialActiveId]);

  // Follow the server when it re-renders on a different workspace (after a switch).
  useEffect(() => {
    setActiveWorkspaceState((current) =>
      current?.id === initialActiveId ? current : (initialActiveWorkspace ?? null)
    );
    // initialActiveWorkspace is a fresh object on every server render; the id is what matters.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [initialActiveId]);

  // Update localStorage and cookie when active workspace changes
  const setActiveWorkspace = (workspace: Workspace | null) => {
    setActiveWorkspaceState(workspace);

    if (workspace) {
      try {
        localStorage.setItem('activeWorkspaceId', workspace.id);
        // Also set cookie for server-side access
        document.cookie = `activeWorkspaceId=${workspace.id}; path=/; max-age=${60 * 60 * 24 * 365}; SameSite=Lax`;
      } catch (error) {
        console.error('Failed to save active workspace:', error);
      }
    } else {
      try {
        localStorage.removeItem('activeWorkspaceId');
        // Remove cookie
        document.cookie = 'activeWorkspaceId=; path=/; max-age=0';
      } catch (error) {
        console.error('Failed to remove active workspace:', error);
      }
    }
  };

  const value: WorkspaceContextValue = {
    activeWorkspace,
    setActiveWorkspace,
    userWorkspaces,
    setUserWorkspaces,
    isLoading,
    isSwitching,
    setIsSwitching,
  };

  return <WorkspaceContext.Provider value={value}>{children}</WorkspaceContext.Provider>;
}

// ============================================
// HOOK
// ============================================

/**
 * useWorkspace - Hook to access workspace context
 *
 * @throws Error if used outside of WorkspaceProvider
 * @returns Workspace context value
 *
 * @example
 * ```tsx
 * function MyComponent() {
 *   const { activeWorkspace, setActiveWorkspace, userWorkspaces, isLoading } = useWorkspace();
 *
 *   if (isLoading) return <div>Loading...</div>;
 *
 *   return (
 *     <div>
 *       <h1>Active: {activeWorkspace?.name}</h1>
 *       <select onChange={(e) => {
 *         const workspace = userWorkspaces.find(w => w.id === e.target.value);
 *         setActiveWorkspace(workspace || null);
 *       }}>
 *         {userWorkspaces.map(w => (
 *           <option key={w.id} value={w.id}>{w.name}</option>
 *         ))}
 *       </select>
 *     </div>
 *   );
 * }
 * ```
 */
export function useWorkspace(): WorkspaceContextValue {
  const context = useContext(WorkspaceContext);

  if (!context) {
    throw new Error('useWorkspace must be used within WorkspaceProvider');
  }

  return context;
}
