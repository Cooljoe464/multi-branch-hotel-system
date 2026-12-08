import type { BranchContext } from './hms';
import type { Navigation } from './navigation';

export type User = {
    id: number;
    branch_id: number | null;
    name: string;
    email: string;
    locale: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    is_global_admin: boolean;
    gdpr_consent_at: string | null;
    gdpr_consent_version: string | null;
    last_login_at: string | null;
    last_login_ip: string | null;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    roles: string[];
    permissions: string[];
    mfa_confirmed?: boolean;
};

export type SupportSession = {
    id: number;
    tenant_id: number;
    scope: 'read' | 'impersonate' | string;
    reason_code: string | null;
    expires_at: string | null;
    impersonated_user_id: number | null;
};

export type PageProps = {
    name: string;
    auth: Auth;
    branch: BranchContext | null;
    entitlements: Record<string, boolean | number> | null;
    navigation: Navigation | null;
    sidebarOpen: boolean;
    supportSession?: SupportSession | null;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
