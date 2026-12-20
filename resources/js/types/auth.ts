export type User = {
    id: string;
    name: string;
    email: string;
    avatar?: string;
    locale?: string | null;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Membership = {
    id: string;
    status: string;
    roles: string[];
    permissions: string[];
    everywhere: string[];
    hasEarnings?: boolean;
};

export type Auth = {
    user: User;
    membership: Membership | null;
    /** M3een staff permissions on admin.m3een.io; empty elsewhere. */
    platform: string[];
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
