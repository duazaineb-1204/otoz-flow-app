# OTOZ Flow app: rebuild plan

Status: plan only, no code yet. Written 2026-11-24 from a read-only pass over the reference codebase (`../otoz-ops/`) and the design (`../artifact/otoz-flow-Finalartifact.html`).

How to read this:
- **Reference** = the old Laravel app. It is the source of **business rules and data**.
- **Design** = the HTML prototype. It is the source of **screens, layout and wording**.
- Where the two disagree, this plan follows the reference for rules and the design for UI, and lists each conflict in section 7 for a decision.

---

## 1. Tech stack and versions

Match the reference (`composer.lock`, `package-lock.json`). Start from the same starter kit the reference was built on (`laravel/vue-starter-kit`), then pin to these versions.

### Backend
| Package | Version |
| --- | --- |
| PHP | ^8.3 (use 8.3.x locally) |
| laravel/framework | ^13.0 (reference locked v13.2.0) |
| inertiajs/inertia-laravel | ^3.0 (v3.0.1) |
| laravel/fortify | ^1.34 (v1.36.2) |
| laravel/wayfinder | ^0.1.14 (v0.1.15) |
| laravel/tinker | ^3.0 |
| pestphp/pest + pest-plugin-laravel | ^4.4 / ^4.1 (v4.4.3) |
| laravel/pint | ^1.27 (v1.29.0), `laravel` preset |
| laravel/pail, mockery, collision, faker | as in reference |
| league/flysystem-aws-s3-v3 | only if S3 is wanted later (local disk first) |

### Frontend
| Package | Version |
| --- | --- |
| vue | ^3.5 (3.5.31) |
| @inertiajs/vue3 + @inertiajs/vite | ^3.0 (3.0.0) |
| vite | ^8.0 (8.0.3), SSR off as in reference |
| tailwindcss + @tailwindcss/vite | ^4.1 (4.2.2) |
| typescript | ^5.2 (5.9.3) |
| reka-ui | ^2.6 (2.9.2), shadcn-vue style components |
| lucide-vue-next | ^0.468 |
| vue-i18n | ^11.4 (11.4.6), `en` + `ja` |
| @vueuse/core, clsx, tailwind-merge, class-variance-authority, tw-animate-css | as in reference |
| eslint 9 (9.39.4), prettier 3 (3.8.1) + tailwind plugin, vue-tsc 2 (2.2.12) | same configs as reference |

### Runtime and tooling
- **Database:** MySQL 8.4 LTS, local database `otoz_flow` with its own app user. The reference doesn't pin a MySQL version. Tests use in-memory SQLite, as in the reference's `phpunit.xml`.
- **Node:** 22.x (22.17 installed).
- **Dev command:** `composer run dev`, the same as the reference. It runs the PHP server (with 32M upload limits), `queue:listen` and Vite together.
- **Other commands:** `composer test` (Pint check + Pest), `composer run ci:check` (ESLint, Prettier, vue-tsc, tests).
- **Fonts:** from the design: Instrument Sans, Noto Sans JP, IBM Plex Mono.

No new libraries beyond this list without approval. The design draws its charts as inline SVG, so no chart library is needed.

---

## 2. Screens and the features behind them

The design is one app shell with hash routes. Here each becomes an Inertia page. Overlays (drawer, modals, popovers) are Vue components.

### 2.1 App shell (every page)
- **Left rail** (232px, collapses to 68px), in three groups:
  - **Work:** Today, Board, Cars, Scan & Fill, Intercom, Finance chase, Shipments, Outcomes.
  - **Insight:** Alerts, Analytics, Copilot, Team.
  - **Support:** Help & words, Account.
  - Each item has a count badge, and the footer shows the signed-in user.
- **Top bar:**
  - Menu toggle.
  - Search pill, which opens the command palette (Ctrl/Cmd+K).
  - **+ New** menu: Add car, Scan a document, New task.
  - EN / 日本語 toggle and light/dark toggle.
  - Bell with the notifications popover.
- **Phone layout** (≤820px): bottom tab bar (Today, Board, Scan, Alerts, More).
- **Always present:** "Ask Copilot" floating button, toast with Undo, and keyboard shortcuts (Esc, `n` for Add car, Enter on rows).
- **Command palette:** grouped results (cars, actions, pages, glossary words) with arrow-key navigation.
- **Basic / Advanced mode:**
  - Basic shows plain help text and only the fields still to fill.
  - Advanced shows field keys and the rule box.

### 2.2 Pages
| Page | What it shows | Backend features |
| --- | --- | --- |
| **Today** | Greeting and summary; "Daily brief" modal; red banners for critical alerts; tiles (Late cars, Waiting on others, Your Intercom, Finance chase); cards: Needs you today, Your Intercom, Waiting on others, Leaving port this week | Late calculation, blocker calculation, my tasks, ETD query |
| **Board** | Stage strip (11 boxes: stages 0–9 plus Inland) with count and late count; filters: text, Late, Blocked, Mine, office (All/Japan/Pakistan); Board or List view; car cards with next action, progress %, owner. No drag and drop: cars move only by completing a stage. | Board query, filters, next-action and progress helpers |
| **Cars** | Search by folder / chassis / country / everything; sort options; lifecycle chips (All, Active, Partially Completed, Fully Completed, Cancelled, Re-auction, Archive); table | Search query, lifecycle and archive filters |
| **Scan & Fill** | Upload → Reading → Review → Applied; error states (can't read, wrong type, several cars); review table with Keep saved / Use document per field and an "I checked it" box for low confidence; Apply to car or Create car | OCR driver interface and review/apply endpoint (see 5.2) |
| **Intercom** | Tabs: To-do, Assigned by me, All open, Completed; task rows with type, due pill and Received pill; Mark received, Complete (with remark), Open car, Delete (creator only) | Communication tasks with several assignees |
| **Finance chase** | Banners for reversed payments and for "Fully Paid set by hand"; table of cars at Finance (paid %, waiting days, final invoice); Ask Finance creates a task | Finance query, manual payment flag |
| **Shipments** | Cars at Forwarder or later, grouped by vessel, with ETD and ETA | Vessel grouping query |
| **Outcomes** | Tabs: Cancelled (Release cancellation), Re-auction (P/L), Open claims (Recycle, Delay, Rebate, Shaken toggles; "still to recover"), Tax docs 200+ days, Fully Completed, Archive | Lifecycle service, claims, archive |
| **Alerts** | Filters: All, Unread, Needs action, Mentions, Deadlines, Stage changes; rows with level pill and Open/Reply; Mark all read | Notifications and alarms |
| **Analytics** | Filters (dealer, destination, stage, make); 4 tiles; SVG chart of car count and average days per stage against target; vehicle aging list; fully-paid sales per currency; "money left on the table" | Aggregate queries |
| **Copilot** | Conversation list, suggestion chips, car context, answers with a "looked up" trail, Helpful/Not helpful | Read-only query tools (see 5.2) |
| **Team** | People (grouped by office: role, online state, current work, Message / Assign task); Messages (channels # general, # japan-office, # pakistan-office, # finance, plus direct messages) | Users and office; chat channels (new: not in the reference) |
| **Help & words** | Tour; "How a car moves" (stage cards); "Rules Flow checks"; glossary | Static content from the stage catalogue |
| **Account** | Profile; Sign-in & security (password, 2-step with recovery codes, delete account); alert preferences; language, theme, Basic/Advanced | Fortify + profile + preferences |
| **Auth** | Login, 2FA challenge, forgot password, reset, invite accept, invalid invite (not found / expired 7 days / used / revoked), verify email, "no company yet" | Fortify + invitations |

### 2.3 Car record drawer (`/cars/{id}`)
**Size and placement:**
- 760px wide, slides in from the right.
- Can go full page, or be minimised to a dock chip at the bottom right.

**Header:**
- Cover photo, folder number.
- Lifecycle or stage pill, late pill.
- Sub-line with year, make, model, chassis, route, dealer and owner.
- Buttons: Ask Copilot, Blueprint, Minimise, Full page, Close.

**Stepper:** 11 segments (done, current, skipped, selected). Clicking a step shows that stage read-only.

**Tabs:**
- **Stage work:**
  - "What to do now" card: the first blocker, or the items still to fill, or "Mark X as completed".
  - Rule box (Advanced mode).
  - Fields for the stage (section 4).
  - Panels for particular stages:
    - Inland request
    - EC expiry warning
    - Inspection failure: repair or re-auction
    - Dispatch records
    - BL Release info
    - Claims checklist
  - Buttons: **Mark stage as completed**, **Cancel car**, **Ask to reopen** (latest completed stage only).
- **Documents:**
  - Important and Other sections, one row per document type.
  - View / Replace (Copy BL: Add version) / Delete / Upload.
  - EC expiry pill; banner for missing important documents.
- **Chat:** threaded comments with replies and @mentions, quick-question chips, "Assign as task".
- **Activity:** time-in-stage bar chart against target (Japan working days); feed with filters (All, Stages, Fields, Documents, Comments).
- **Details:** identity, purchase, sale price, destination (Change), dealer, purchase source, inspection rule, accessories, payment, owner. **Edit identity** button.

### 2.4 Modals
1. Complete stage (says where the car goes next and which stages it skips).
2. Cancel car (reason required, plus a note).
3. Set payment by hand (status and reason).
4. Add car: 7 sections. Essentials are required: folder no. (next free number pre-filled), reference no., purchase date, make, chassis. Then Purchase, Vehicle, Specs, Auction & shipping, Accessories, Special case.
5. Upload document.
6. View document (photos can be set as cover).
7. Delete document.
8. Record a dispatch.
9. Ask to reopen.
10. Edit identity.
11. Blueprint.
12. Daily brief.
13. Tour.
14. New task (several assignees; done-when rule; deadline).
15. Complete task.
16. Set up 2-step sign-in.
17. Delete account.
18. Choose another inland company.

---

## 3. Data model

The reference's ticket (`zoho_new_task`) is split across otoz.ai's shared `car_detail` table and ten numbered stage tables. In this app:
- **One `cars` table is the ticket** (one row per folder). It holds the vehicle columns Flow actually uses.
- **Each stage gets one table, named by purpose**, with one row per car.

All money is a `decimal(12,2)` amount plus a `char(3)` currency. Every table has timestamps. Every FK cascades from `cars` unless noted.

### 3.1 People
| Table | Fields | Notes |
| --- | --- | --- |
| `users` | name parts, email, password, 2FA columns (Fortify), phone, address, country, city, gender, `office` (japan/pakistan), `job_title`, `locale`, `theme`, `ui_mode` (basic/advanced), `notify_critical`, `notify_mentions`, `notify_success`, `is_admin`, `last_seen_at` | Replaces `is_zoho_user`: every user here is an Ops user. |
| `invitations` | email, token hash, invited_by, expires_at (7 days), accepted_at, revoked_at | Admins invite users; in the reference otoz.ai wrote these. |

### 3.2 Lookups
These replace the reference's shared reference tables.
- `makes`
- `car_models`: `make_id`, name, model_code. Add Car checks that the model belongs to the make.
- `countries`: name, `inspection_required` bool, `default_port_id`. This replaces the hard-coded inspection list.
- `ports`: name, country, kind (load or destination).
- `dealers`: name, country, contact.
- `auction_sites`, `shipping_agents`, `yards`, `inland_companies` (name, email, phone), `inspection_companies` (name, country).
- Seeded from the reference's config lists and the design's values.
- Small fixed lists stay in `config/flow.php`, as in the reference:
  - currencies (JPY default, USD, EUR, GBP)
  - fuel, transmission, steering, drive
  - document types, accessory list, cancel reasons

### 3.3 Ticket
**`cars`**
| Group | Fields |
| --- | --- |
| Identity | `folder_no` (unique; format `YY-N`), `reference_no`, `chassis_no` (unique), `lot_no`, `pos_no` |
| Vehicle | `make_id`, `car_model_id`, `model_code`, `registration_year`, `manufacture_month`, `mileage_km`, engine, fuel, transmission, steering, drive, colours, doors, seats |
| Trade | `dealer_id`, `destination_country_id`, `destination_port_id`, `load_port_id`, `auction_site_id`, `shipping_agent_id`, `purchase_source` (auction_site / local_dealer), `purchase_date`, purchase price + currency, sale price + currency |
| Workflow | `current_stage` (0–9), `stage_entered_at`, `owner_id`, `inspection_override` bool, `has_shaken` bool, `cover_document_id` |
| Lifecycle | `lifecycle_status` (active, cancelled, partially_completed, fully_completed, re_auctioned), `cancel_reason`, `cancelled_at`, `cancelled_at_stage`, `archived_at` |
| Claims | `delay_claim_status`, `rebate_claim_status`, `shaken_claim_status` |
| Audit | `created_by` |

- **Accessories:** a `car_accessories` table (`car_id`, accessory key). Any row means the Accessories stage applies.

### 3.4 Stage tables (one row per car; `car_id` unique)
| Stage | Table | Fields to keep |
| --- | --- | --- |
| 0 Car Sale | `stage_car_sales` | vehicle_check, import_rule, inspection_required, accessories_required, customer_approval, proforma_invoice, auction_payment, car_purchased |
| 1 Data Entry | `stage_data_entries` | shipping_partner, auction_sheet_status, auction_invoice_status. The other required fields live on `cars`. |
| Inland | `inland_requests` (one or more per car) | company_id, party_mode, sender_name, receiver_name, channel, status (pending / replied / cancelled / timed_out), approval_status, requested_at, reply_due_at, replied_at, approved_at, receiver_at, notes. The yard is `cars.yard_id` (chosen on Add Car); `in_land_transport` is on the export-cert row, as in the reference. |
| 2 Export Cert | `stage_export_certs` | **Japan side:** ad_received_date, issue_ec, issue_ec_date, ec_expiry_date, ad/ec upload statuses. **Pakistan side:** share_ec, english_ec, english_ec upload status, in_land_transport, yard_id. **Insurance (optional):** insurer, status, refund amount + currency, application_id. One table replaces the reference's JP/PK split; the two sides stay separately editable. |
| 3 Insp & Ship | `stage_inspections` | apply_inspection, inspection_company_id, inspection_date, inspection_result, fail_reason, ic_issue_date, ic_validity_months, ic_expiry_date, booking_status, repair_decision |
| | `inspection_repair_cycles` | cycle_number, status, failure_reason, quoted and actual cost, repair_date, invoice_uploaded, customer re-inspection approval, re-inspection requested / cost / date / result. This is the only place repair data lives (the reference also copied it onto stage_three). |
| | `reauction_records` | reason, status, sale_method, buyer or dealer, auction_site, lot, purchase price, sale price, profit/loss (each + currency), sale_date |
| 4 Forwarder | `stage_forwarders` | request_consignee_detail, consignee name / phone / id / address / email, company name / email, incorporate_cost (Done / Not Yet), bl_copy_status, bl_copy_issue_date, review_consignee_details, shipping_invoice_status, vessel_name, port_of_loading (optional), etd, eta, car_boarded, export_document. The reference's old BL duplicates are not carried over. |
| 5 Finance | `stage_finances` | share_final_invoice, payment_status (Not Paid / Partially Paid / Fully Paid), payment_percentage, payment_source (manual / ledger), manual_reason, send_docs_approval |
| 6 BL Release | `stage_bl_releases` | bl_dispatch_method (Courier / Email-WhatsApp / Surrender), bl_courier_tracking_id, bl_delivery_status, dispatch_date. `payment_verified` is not stored; it is worked out from Finance. |
| 7 Docs Dispatch | `document_dispatches` (many per car) | documents (json list), method, tracking_no, sent_to, dispatched_at, expected_delivery_at, receipt_status, receipt_confirmed_at. This is the only source of truth; the stage's flags are worked out from it, where the reference stored both. |
| 8 Accessories | `stage_accessories` | acc_required, dispatch_date, tracking_no, cost + currency |
| 9 Completed | `stage_closings` | recycle_fee + currency, recycle_app_date, recycle_app_status, recycle_payment_received |

### 3.5 Workflow history
| Table | Fields |
| --- | --- |
| `stage_completions` | car_id, stage_key (11 keys including inland), completed_at, completed_by. Unique (car, stage). This is the only completion record; the reference's `data_complete` flag is dropped. |
| `stage_reopen_requests` | car_id, stage_key, reason, requested_by, status (pending / approved / refused), decided_by, decided_at, refusal_reason |
| `stage_history` | car_id, stage_key, entered_at, exited_at, calendar_days, working_days. Merges the reference's two delay tables. |
| `activity_logs` | car_id, user_id, type (created / updated / moved / document / comment / cancelled / …), field, old value, new value, message |

### 3.6 Documents, chat, tasks, alerts
| Table | Fields |
| --- | --- |
| `documents` | car_id, type (catalogue key), path, disk, original_name, mime, size, sha256, version (Copy BL keeps every version), uploaded_by, type_checked bool |
| `comments` | car_id, parent_id, user_id, body |
| `comment_mentions` | comment_id, user_id |
| `communication_tasks` | number (`MCT-0001`), car_id nullable, title, type (call / document / visit / whatsapp / email / follow_up / other), description, required_document_type, assigned_by, completion_rule (any / every), due_at, status, completed_at, completion_note |
| `communication_task_assignees` | task_id, user_id, status, received_at, completed_at, note. The reference's old single-assignee columns are dropped. |
| `communication_task_events` | the audit trail for tasks |
| `alarms` | car_id, type, stage, due_at, triggered_at, resolved_at, status (pending / triggered / resolved / cancelled), escalation_level, meta json. Unique (car, type). |
| `notifications` | Laravel's standard notifications table (`read_at`), with level (critical / warning / info / success) and kind (mention / deadline / stage / task) in `data`. Replaces the reference's P/R legacy shape. |
| `chat_channels`, `chat_messages` | new, for the Team page: channel or direct message, user, body, optional car_id |
| `copilot_conversations`, `copilot_messages` | only if Copilot is built (5.2) |

### 3.7 Dropped from the reference on purpose
These are all legacy or duplicated in the reference:
- `log_id`
- `zoho_images`
- `stage_one.pos_no/lot_number/year`
- `stage_one.data_complete`
- the BL columns duplicated on stage_four
- `stage_bl.payment_verified`
- repair columns duplicated on stage_three
- the `reauction_*` columns on the ticket
- the single-assignee columns on tasks
- `flow_alarms.alarm_key/title`
- the `car_id` copy on every stage table
- the dead `stage-two-pk` route

---

## 4. Business rules to keep

### 4.1 Stages and order
| # | Key | Label | Team | Target (working days) | Applies when |
| --- | --- | --- | --- | --- | --- |
| 0 | car_sale | Car Sale | JP | 3 | always |
| 1 | data_entry | Data Entry | JP | 2 | always |
| – | inland | Inland (board column) | JP | 5 | always; runs alongside |
| 2 | export_cert | Export Cert | JP + PK | 10 | always |
| 3 | insp_ship | Insp & Ship | JP | 7 | Car Sale `inspection_required = Yes` |
| 4 | forwarder | Forwarder | PK | 7 | always |
| 5 | finance | Finance | PK | 10 | always |
| 6 | bl_release | BL Release | PK | 3 | always |
| 7 | docs_dispatch | Docs Dispatch | PK | 5 | BL method is not Surrender |
| 8 | accessories | Accessories | JP | 5 | Car Sale `accessories_required = Yes` |
| 9 | completed | Completed | JP | 10 | always |

- One `StageCatalog` class is the only place stage numbers, keys, labels and targets are defined. The reference copies them in five places.
- One rule engine defines what each stage needs (`missingFields(car, stage)`), and the frontend reads its output. The reference duplicates these rules between a service and its controller.

### 4.2 How a car moves
- A stage is completed only via **Mark stage as completed**. It is refused if any required non-document field is missing, or if the stage is already completed.
- Completing a stage:
  1. records the completion
  2. moves to the next stage that applies
  3. sets `stage_entered_at`
  4. writes stage history and activity ("Moved to X")
  5. re-syncs alarms
  6. refreshes the lifecycle
- **Documents never block completion.** A missing document starts reminders at 24h / 2d / 5d / 7d instead. One exception: the Japan side of Export Cert needs its EC and AD files, unless their status is Not Applicable.
- Locks:
  - A stage is locked until the previous applicable stage is completed.
  - BL Release is also locked until Finance is Fully Paid.
  - A completed stage is read-only.
- Field changes are saved one field at a time (`PATCH {field, value}`), validated on the server against that stage's allowed values, and logged.

### 4.3 Rules for each stage
**Car Sale (0)**
- Required: vehicle_check, import_rule, inspection_required and accessories_required filled; customer_approval true; auction_payment filled; car_purchased true. Proforma invoice is a document (does not block).
- Add Car pre-fills: car_purchased = true, import_rule = Pending, accessories from the checkboxes, inspection from the country rule, has_shaken.

**Data Entry (1)**
- Required: folder_no, purchase_date, auction_site, load port, make, chassis_no, purchase_price, shipping_partner. Model is optional. Auction sheet and invoice are documents.
- Completing it opens the **Inland** column. `current_stage` stays 1.

**Inland**
- A request can be sent only after Data Entry is complete (or the Japan side of Export Cert is done).
- Sending a request sets `reply_due_at` = +24h and in_land_transport = In Progress. If no reply arrives in time, the request is marked timed_out.
- Choosing a different company cancels the open request. It never picks the next company automatically.
- Approval needs sender and receiver details when the parties are separate.
- Completing Inland (`receiver_at` set, yard set) marks the request approved and transport Done, then moves `current_stage` to 2.

**Export Cert (2)**
- The Japan side comes first: has_shaken, AD received date + file, EC issue date, expiry date + file.
- The Pakistan side opens after that and needs share_ec, english_ec and in_land_transport.
- Insurance is optional.
- Next stage is 3 if inspection applies, otherwise 4.

**Insp & Ship (3)**
- If apply_inspection is No, nothing else is needed.
- Otherwise it needs company, date, result, IC issue date and booking status.
- IC expiry = IC issue date + validity (1, 3 or 6 months).
- Failed result:
  - A fail reason and a decision are needed. Once set, the decision can't be changed.
  - **Repair:**
    - Each repair opens a cycle.
    - Completing a repair needs a date, the actual cost and the invoice.
    - Re-inspection Pass completes the stage.
    - Re-inspection Failed resets the decision.
    - If re-inspection is declined, the invoice and customer approval are needed instead.
  - **Re-auction:** only one active re-auction record per car.
    - Recording the sale needs a buyer or dealer (local sale) or an auction site.
    - P/L = sale − purchase, worked out only when both are in the same currency.
    - The car then becomes partially_completed at stage 9, its alarms are cancelled, and it is archived.
    - While a re-auction is in progress, only Insp & Ship can be edited.

**Forwarder (4)**
- Required: consignee request status, consignee name / phone / address, company email, incorporate_cost, bl_copy_status, review_consignee_details, shipping_invoice_status, vessel, ETD, ETA. car_boarded and export_document must be true.
- Optional: consignee id, company name, port of loading.
- Documents: BL copy, shipping invoice, ED.

**Finance (5)**
- Required: final invoice shared, payment Fully Paid, send-docs approval.
- Without the ledger, payment is set by hand. The reason is recorded, and the Finance chase page flags these cars.

**BL Release (6)**
- Edits and completion need Fully Paid.
- Required: dispatch method and delivery status. If the method is Courier, a tracking ID is also required; Courier + Dispatched without one is refused.
- Next stage:
  - Courier or Email/WhatsApp → 7.
  - Surrender → skips Docs Dispatch → 8 if accessories apply, otherwise 9.

**Docs Dispatch (7)**
- EC, BL and IC (if inspected) must be dispatched. Each dispatch record has a tracking number if sent by courier.
- dispatch_to, dispatch_date and delivered are worked out from the records.
- Receipt is asked about 5 days after a courier dispatch.

**Accessories (8)**
- If acc_required is No, nothing else is needed.
- Otherwise it needs dispatch date, tracking no. and cost.

**Completed (9)**
- Required: recycle fee, application date, recycle payment received.

### 4.4 Lifecycle and archive
- **Cancel:**
  - Allowed only from stages 0–4, and needs a reason (max 2000 characters).
  - Sets status, reason, time and stage, then archives the car.
  - vehicle_check is set to No.
  - The car's pending alarms are cancelled. This fixes a gap in the reference.
- **Release cancellation:** only while the stage the car was cancelled at is still cancellable. The car returns to active at the same stage.
- **Refresh rule:**
  - At stage 9 with the recycle claim complete → fully_completed if all internal claims are done, otherwise partially_completed.
  - Before that → active.
  - Internal claims count as done at Received / Completed / Not Applicable. Shaken counts only if `has_shaken` is set.
- **Archive:**
  - Cancelled, re-auctioned, partially and fully completed cars are archived once, stamped with the date of that event.
  - The Archive view shows the last 18 months (configurable). Rows are never deleted.
  - `flow:process-archives` runs every 15 minutes.
- **Tax docs:** a car more than 200 days past purchase that lacks its Auction Document or Export Certificate is listed on Outcomes.

### 4.5 Time, late cars and alarms
- **Working days** skip weekends and Japanese holidays. The list is kept in config, as in the reference.
- **Late:** working days in the current stage are over the threshold (see conflict C4).
- **Alarm scheduler** (`flow:process-alarms`, every 15 minutes; active cars only):

| Alarm | Fires |
| --- | --- |
| Auction sheet missing | 12h after purchase |
| Auction invoice missing | 24h after purchase |
| Auction invoice payment | 24h after the invoice is uploaded |
| Inland request missing | 24h after it becomes possible |
| Inland reply | 24h after the request |
| Yard arrival | 5 and 8 working days after transport is Done; escalation emails at 10 and 13 |
| Consignee missing | 7 days after purchase, then weekly |
| Certificate expiry | 7, 5, 3, 2 and 1 days before the EC or IC expires |
| Document receipt | 5 days after a courier dispatch |
| Missing documents | 24h / 2d / 5d / 7d after a stage completes without them |
| Important documents missing | at once: EC and AD from stage 2, ED from stage 4 |

- **Purchase source:** auction-site purchases get strict deadlines; local-dealer purchases get a configurable extra allowance (default 0).
- **Email safety:** outside production, every email goes to one safe address. Real recipients come only from env settings.

### 4.6 Documents
- **Types:** auction_sheet, auction_document, auction_invoice, proforma_invoice, export_certificate, english_ec, export_document, ed_document, inspection_certificate, copy_bl, original_bl, bl_surrendered, shipping_invoice, commercial_invoice, repair_invoice, insurance_document, cancellation_document, recycle_paper, yard_pictures.
- **Important:** export_certificate, auction_document and ed_document. All other types are standard.
- **Upload rules:**
  - Max 30 MB. Allowed: jpg, jpeg, png, gif, webp and pdf. svg is dropped (it can carry scripts).
  - Only yard pictures accept several files.
  - Replacing needs an explicit confirmation.
  - Copy BL keeps every version and can't be deleted.
  - Duplicates are detected by sha256.
- A slot's status ("Uploaded") comes from whether the file exists. It is never just a flag.
- Uploading an auction sheet or auction invoice sets purchase_source to auction_site.
- An upload that matches a document task completes that task.
- **Storage:** the local `public` disk, behind authorised download routes. S3 can be added later.

### 4.7 People, chat and tasks
- **Mentions:** `@handle` (the name, lowercased, letters and digits only), matched among other users. Each match notifies that user.
- **Intercom tasks:**
  - Need a deadline and at least one assignee. The done-when rule is "any assignee" or "every assignee".
  - An assignee must mark a task received before completing it.
  - Only the creator can reassign, change the deadline or delete.
  - Reminders go out 4, 2 and 1 days before, on the due date, and 1 day overdue.
- **Inspection default:**
  - It comes from the destination country's `inspection_required` flag. Seeded Yes for Pakistan, Jamaica, Kenya and Saint Kitts & Nevis.
  - The "client requested inspection" override forces Yes.
  - It is applied again whenever the destination or the override changes.
- **Money:**
  - Currencies are JPY, USD, EUR and GBP. Nothing is ever converted between them.
  - JPY amounts are whole yen.
  - Purchase price is required on Add Car.
  - Sale price is optional. When both prices are in the same currency, the sale price must be higher; otherwise it only has to be above 0.
- **Uniqueness:** folder_no and chassis_no are unique. The next free folder number is suggested.

### 4.8 Who can do what
The reference has no roles: any Ops user can do anything. This app keeps that, plus a few gates, enforced by Laravel policies and tested:
- Users must be signed in and email-verified. There is no public registration; users join by invite.
- `is_admin` users can:
  - invite and remove users
  - approve or refuse reopen requests (otoz.ai's admin did this in the reference)
  - edit lookup lists
- Task rules: only the creator deletes, reassigns or changes the deadline; only an assignee can receive or complete.
- Setting Fully Paid by hand needs a reason. Whether to restrict it to a Finance role is conflict C6.

---

## 5. What is left out, and what is deferred

### 5.1 Left out unless you ask
- **Shared-database plumbing:**
  - The column-write contracts with otoz.ai (`contracts/`, `T1WriteContractTest`).
  - SQL views for otoz-connect / otoz.ai.
  - Stub migrations for otoz.ai's tables.
  - The legacy `zoho_*` naming.
- **Cross-app messaging:**
  - The signed outbox/inbox with otoz.ai (`integration:*` commands).
  - Shared feature switches (`ops:switch`).
  - The BL Release approval that waits for otoz.ai.
  - Reopen requests arriving from otoz.ai (replaced here by in-app admin approval).
- **Connect (dealer portal):**
  - The linked-car "Connect" pill.
  - Consignee read-only from the dealer, and consignee correction requests.
  - Cover-photo and dispatch views for dealers.
  - The Connect link report.
- **Dealer car sync** that creates tickets from otoz.ai's `car_detail` on every board load.
- **Legacy CSV import** and the legacy inland audit and backfill commands.
- **KurumaBook ledger webhook:** payment is set by hand instead. The "ledger" source stays in the schema for later.
- **Messaging services:**
  - WhatsApp (Meta webhook and outbound messages).
  - Team WhatsApp: it was log-only in the reference anyway.
- **Multi-tenancy** (`clients`, `client_user`, `client_dealers`, `ClientScope`). This is one company for now; it was off by default in the reference too.
- **Deploy workflow** (GitHub Actions to AWS) and its tests.

### 5.2 In the design but external: deferred, decide later
- **Copilot:**
  - First version: the page, history and read-only lookup tools (search, blockers, overdue, payments, document gaps, pipeline summary, delay history, WhatsApp draft) answered by rules, as in the design.
  - Later: plugging in an LLM provider (the reference used Gemini) needs approval of the provider and its API key.
- **OCR for Scan & Fill:**
  - First version: the full review/apply flow behind an `OcrDriver` interface, with a manual "no driver" mode (upload, pick the type, type or confirm the values).
  - Later: Google Document AI (as in the reference) needs approval and credentials.
- **S3 storage:** local disk first.
- **Phone push notifications:** the design marks them as a proposal.

---

## 6. Build order

Each step is full-stack where it applies: migration, model, validation, policy, routes, page/components, tests. Each step ends with a commit in `otoz-flow-app/`.

**Phase 0: Foundation**
1. Scaffold from the Laravel Vue starter kit. Pin versions (section 1); copy the lint, format and test configs and the `composer run dev` style; Git init.
2. Set up the local MySQL `otoz_flow` and `.env` (no secrets copied). Sessions, cache and queue in the database. Test environment on SQLite.
3. Auth with Fortify: login, logout, forgot/reset password, email verification, 2-step sign-in with recovery codes, invite-only signup (invitations, 7-day expiry, invalid states), "no access" screen. Admin seeder command.
4. Design system:
   - Design tokens (light/dark), fonts, the base components (button, pill, chip, segmented control, tile, toast, modal, drawer, popover).
   - App shell: rail, top bar, phone tab bar.
   - i18n `en`/`ja` setup, theme toggle, Basic/Advanced preference saved on the user.

**Phase 1: Core data and the board**

5. Lookups: migrations, seeders and models for makes, models, countries, ports, dealers, auction sites, shipping agents, yards, inland and inspection companies. `config/flow.php` constants.
6. `StageCatalog` and the stage rule engine (unit-tested on its own: which stages apply, required fields, next stage, blockers, progress %).
7. `cars` and Add Car: the modal with 7 sections, server validation, uniqueness, next folder number, pre-fills (inspection rule, accessories).
8. Board: stage strip, columns, cards, list view, filters (text, late, blocked, mine, office). Working-days helper with holidays.
9. Car drawer shell: header, stepper, tabs, Details tab, Edit identity (inspection rule applied again).

**Phase 2: Stage work**

10. Stage tables and field editing: one PATCH endpoint per stage, validated against allowed values, logged in activity. Stage Work tab with field controls, Basic/Advanced, "what to do now".
11. Stage completion: Complete modal, advance and skip logic, locks, stage history, activity feed.
12. Inland: request, reply, change company, timeouts, arrival at yard, the board column.
13. Export Cert: Japan/Pakistan split and the gate, EC expiry.
14. Insp & Ship: inspection-failure workflow, repair cycles, re-auction with P/L.
15. Forwarder, Finance (payment by hand + reason), BL Release (fully-paid lock, Surrender skip).
16. Docs Dispatch: dispatch records and receipt; Accessories; Completed (recycle claim).
17. Lifecycle: cancel, release cancellation, refresh rules, internal claims, archive command.

**Phase 3: Documents and collaboration**

18. Documents: upload, view, replace, delete, Copy BL versions, dedup, cover photo, important-docs banner, document reminders. Also: "Repair completed" (step 14) must then need the repair invoice uploaded, as in the reference; the Japan side of Export Cert accepts "Not Applicable" for the AD/EC files.
19. Comments: threads, replies, @mentions, quick questions, assign as task.
20. Intercom: tasks, several assignees, receive and complete, rules, Intercom page, Daily brief.
21. Alarms and notifications: alarm scheduler (`flow:process-alarms`), notifications table, bell popover, Alerts page, alert preferences, email safety rule.
22. Ask to reopen: request from the drawer, admin approve/refuse, the reopen effect on stages.

**Phase 4: Other pages**

23. Today page.
24. Cars page with search modes and lifecycle chips.
25. Finance chase.
26. Shipments.
27. Outcomes.
28. Analytics (SVG charts, aging list).
29. Command palette.
30. Team (people) and Account pages: profile, security, alerts, language and look, delete account.
31. Help & words, glossary, tour, Blueprint modal.
32. Scan & Fill with the manual OCR driver.
33. Team messages (channels and direct messages).
34. Copilot with rule-based read-only tools.

**Phase 5: Hardening**

35. Full Japanese translation pass.
36. Accessibility and phone layout pass against the design.
37. Seed realistic demo data matching the design's sample cars (the design has a "Reset demo data" action).

---

## 7. Conflicts to decide

Each conflict has a default, which is what the plan does unless you say otherwise.

| # | Topic | Reference | Design | Default |
| --- | --- | --- | --- | --- |
| C1 | Stage numbering | `current_stage` 0–9; Inland is a board column only | 11 steps, Inland as step 2 | Keep 0–9 + Inland column in data; show 11 steps in the UI as the design does |
| C2 | Field options (e.g. auction_payment, proforma, booking status, Copy BL status) | Pending / Invoice Paid; Sent / Not Sent; Requested / Confirmed / Cancelled … | Paid / Scheduled; document slot; Booked / Waiting … | Reference values, design layout |
| C3 | Cancellable stages | 0–4 (Car Sale to Forwarder) | 0–5 (to Finance) | 0–4 |
| C4 | When a car is "late" | More than 3 working days in any stage (configurable) | Days in stage over that stage's own target | The design's per-stage targets; the 3-day threshold as the fallback |
| C5 | Inspection companies and auction sites | EAA, QISJ, ATJ, JEVIC, Others; iAuc / USS / As Net / Other | JEVIC, QISJ, Autoterminal; USS Tokyo, TAA Kinki … | Reference lists, editable as lookups |
| C6 | Manual Fully Paid | Any Ops user | Banner says "a Finance role should be required" | Any user + required reason; add a Finance role only if you want it |
| C7 | Export Cert Pakistan gate | Japan side done (Inland not checked) | Text says "Japan side **and Inland**", code checks Japan only | Japan side only, as both do in code |
| C8 | Owner per stage | No owner | One owner per stage (`OWNER_BY_STAGE`) | `owner_id` on the car, set from a per-stage default owner in settings |
| C9 | Team chat channels | Not in reference | Team → Messages | Build in Phase 4, after the core |
| C11 | Accessories list on Add Car | 25 vehicle features (air bags, sun roof …) in `vehicleAccessories.js` | 6 extras to send (spare key, floor mats …) | Reference list in `config/flow.php`; switch to the design's if the Accessories stage is about extras shipped separately |
| C12 | Port required at Data Entry | Destination port (`port_id`); port of loading is optional, set at Forwarder | "Port of loading" field at Data Entry | Destination port required at Data Entry (rule engine); port of loading optional |
| C10 | Email for profile | Locked; otoz.ai admin changes it | Same | Admin can change it in this app |

---

## 8. Open questions
1. Is one company enough, or will a second client need its own isolated data soon? That would bring back multi-tenancy.
2. Who should be `is_admin` at first, and should admins also be the only ones who can edit lookup lists?
3. Do you want Copilot and Scan & Fill to call real AI/OCR services later? If so, which providers?
4. Should emails actually send in development (via Mailpit or similar), or just go to the log?
