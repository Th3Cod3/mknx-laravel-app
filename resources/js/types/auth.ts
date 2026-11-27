export type User = {
  id: string;
  name: string;
  person: {
    id: string;
    first_name: string;
    last_name: string;
  } | null;
  email: string;
  email_verified_at: string | null;
};

export type Auth = {
  user: User | null;
  impersonating: boolean;
  permissions: string[];
  roles: string[];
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
