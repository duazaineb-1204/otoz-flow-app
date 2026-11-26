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

## D2. Second comparison with the design

Compared each screen with `artifact/otoz-flow-Finalartifact.html` by its
headings, subtitles, section titles, table headers and buttons, plus side by
side screenshots of Today and the command palette (dark mode). Changed:

- **Today:** office clocks in the date line ("Japan 18:00 · Pakistan
  14:00"); the design's summary sentence (late, waiting on others, your
  Intercom tasks); "Scan a document" button; the dismissible "New layout"
  banner with "Take the tour" (dismissal remembered per browser, works
  without storage); stat tiles now read label, number, short note, with
  the design's coloured left edges (red, amber, navy, green).
- **Rail:** count badges for Board (active cars), Intercom (your open
  tasks), Finance chase (cars at Finance) and Alerts (unread, highlighted);
  the account footer shows title · office when set, as in the design.
- **Floating "Ask Copilot"** button on every page except Copilot (hidden on
  phones, where it would cover the tab bar).
- **Cars:** design subtitle; columns Folder, Car (chassis under it), Status,
  Destination, Dealer, Payment, Days in stage; "Add car" button.
- **Finance chase:** design subtitle; columns Folder, Car, Buyer, Payment,
  Paid, Waiting, Final invoice, Action; lowest paid share first, then
  longest waiting (the design's order).
- **Shipments, Outcomes, Analytics, Help:** the design's subtitles.
- **Copilot:** design chips ("Which cars are late?", "Which cars need
  payment?", "Summarise the pipeline", plus overdue tasks), "Pilot · on"
  and "New chat". Fixed in passing: "Which tasks are overdue?" matched the
  stuck-cars rule before the tasks rule.
- **Command palette:** opens on a "Cars" section (first active cars, with
  chassis and stage) above "Actions", with section headings and the key
  hint "↑↓ to move · Enter to open · Esc to close".
- Japanese for every new string, mostly taken from the design's own
  Japanese text.

Left as they are, on purpose:

- **Scan & Fill "Or try a sample"** cards are a demo device of the design
  (fake documents). The app reads real uploads instead.
- **Analytics** keeps its three panels; the design's KPI row ("Past stage
  target", "Missing docs", …) and "Money left on the table" need data the
  app does not track yet (tax-document recovery amounts).
- **Help** has no "What is in OTOZ Flow v2" changelog table; it described
  the design's migration from the old app, not this app.
- **Copilot** has no "Draft WhatsApp" or "Why can't X complete?" chips:
  Copilot is read-only and rule-based (no AI model), so it cannot draft
  messages.
- **Light mode** was not compared side by side this time (the design file
  keeps its own theme setting); no colours changed in this pass, so the
  earlier light-mode check still holds.
