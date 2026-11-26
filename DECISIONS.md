# Decisions

Decisions made while finishing and hardening OTOZ Flow, newest item last.
Each entry says what was decided and why, so a later reader can disagree
with the reason rather than guess it.

## D1. Reversed payments and payment history

- **One history table, `payment_events`.** Every payment set by hand, every
  reversal and every resolution is one row: kind (`payment`, `reversal`,
  `resolved`), status before and after, share paid after, reason, who and
  when. Rows are never edited or deleted. The activity log gets a matching
  entry, so the Activity tab tells the same story.
- **People record reversals; nothing applies them automatically.** The
  design says "KurumaBook never applies a reversal by itself", and there is
  no ledger integration in this app. Finance records the reversal with the
  share still paid (0–99 %) and a reason (for example the ledger reference).
- **Reversal at any stage, not only at Finance.** A reversal usually
  arrives after Finance is done (the car is at BL Release or later), so
  reverse and resolve work on any active car. Closed cars are refused,
  through the same `update` car policy as every other change.
- **The hold.** Only a reversal after **Fully Paid** opens a hold
  (`reversal_open_at` on the finance row). While it is open:
  - a critical "Payment reversed" alert goes to everyone (alert preferences
    still apply);
  - BL Release shows the blocker "Payment reversed: resolve before BL
    Release" and cannot be completed. This blocker replaces "Waiting for
    full payment", so the reason is clear;
  - the drawer shows the design's red banner on every stage, and Finance
    chase shows one banner per car with "Open car".

  A reversal of a part payment changes the share and is recorded, but opens
  no hold, because BL Release is already blocked until Fully Paid.
- **Resolving.** "Paid again" sets Fully Paid (by hand, with the reason) and
  lifts the hold. Setting Fully Paid by hand at Finance lifts it too.
- **If the BL is already out**, the app cannot pull it back. The banner
  tells people to check that and agree the next step with Finance, as in
  the design.
- **Demo data:** 26-915 (at BL Release) has an open reversal; 26-916 (at
  Docs Dispatch) had a reversal that was resolved the next day.
