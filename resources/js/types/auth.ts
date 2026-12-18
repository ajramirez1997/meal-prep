export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    role: 'admin' | 'customer';
    email_verified_at: string | null;
    phone?: string | null;
    /** Delivery address saved on the customer's profile. */
    address?: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};
