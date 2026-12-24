/** Every account gets one free trial that starts at sign-up; no card is collected. */
export const TRIAL_DAYS = 30;

const DAY_MS = 24 * 60 * 60 * 1000;

export interface TrialStatus {
  endsAt: Date;
  /** Whole days remaining, rounded up; 0 once the trial has ended. */
  daysLeft: number;
  active: boolean;
}

/**
 * Trial window for an account created at `signedUpAt`. Mirrors the Laravel rule
 * (`trial_ends_at` = registration + 30 days) until the dashboard reads it from the API.
 */
export function trialStatus(signedUpAt: Date, now: Date = new Date()): TrialStatus {
  const endsAt = new Date(signedUpAt.getTime() + TRIAL_DAYS * DAY_MS);
  const remainingMs = endsAt.getTime() - now.getTime();

  return {
    endsAt,
    daysLeft: Math.max(0, Math.ceil(remainingMs / DAY_MS)),
    active: remainingMs > 0,
  };
}
