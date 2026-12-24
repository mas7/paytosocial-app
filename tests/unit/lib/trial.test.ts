import { TRIAL_DAYS, trialStatus } from '@/lib/trial';

const signedUp = new Date('2026-10-01T10:00:00Z');

describe('trialStatus', () => {
  it('ends the trial exactly 30 days after sign-up', () => {
    expect(TRIAL_DAYS).toBe(30);
    expect(trialStatus(signedUp, signedUp).endsAt.toISOString()).toBe('2026-10-31T10:00:00.000Z');
  });

  it('counts the remaining days, rounding a partial day up', () => {
    const status = trialStatus(signedUp, new Date('2026-10-09T15:00:00Z'));

    expect(status.daysLeft).toBe(22);
    expect(status.active).toBe(true);
  });

  it('reports an ended trial with zero days left', () => {
    const status = trialStatus(signedUp, new Date('2026-11-02T00:00:00Z'));

    expect(status.daysLeft).toBe(0);
    expect(status.active).toBe(false);
  });
});
