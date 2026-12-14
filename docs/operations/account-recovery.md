# Staff-assisted account recovery

For a seller who can no longer receive email at their sign-in address (F-009 B10/B11c,
[ADR-0018](../decisions/0018-account-recovery-and-payment-instruction-protection.md)). Everyone else uses "Lupa kata sandi?" on the sign-in page.

**Why it is strict:** whoever controls the account can change the bank account customers transfer to. A wrong
recovery is a theft of customers' money, not just an account issue.

## Who may do it

Only the founder (Rengga), or a person the founder names in writing for this task. Never someone asked to do it by the
requester, a pilot partner or another seller.

## Proof of identity (all three)

1. The request comes from the **WhatsApp number stored on the organization profile** (Pengaturan → Profil), not a new
   number.
2. A photo of the requester's **KTP**, whose name matches the **account-holder name in the organization's payment
   instructions** (rekening atas nama). Look at it, do not store it; delete it from the chat afterwards.
3. The requester names **two recent booking references with their amounts** (e.g. `KNC-0042 Rp1.200.000`), checked in
   the admin booking search (`/admin/pesanan`).

If any one fails: refuse, and tell the requester to contact us from the stored WhatsApp number. Never "partly" recover.

## Do it

Only through the artisan command — never SQL, tinker or the database console:

```bash
php artisan account:recover <old-email> <new-email> --staff="<your name>"
```

It asks for confirmation, then in one step:

- sets the new email, already verified;
- replaces the password with a random one, so **every session and "ingat saya" cookie ends**;
- writes the audit event `auth.account_recovered` with actor `rakyt_staff:<your name>`;
- blocks payment-instruction changes for **24 hours** (so a mistaken recovery cannot redirect money at once);
- emails a password-reset link to the new email and a notice to the old address.

It refuses the platform admin and anyone without an organization (they can simply sign up again).

## Afterwards

1. Tell the seller over WhatsApp: open the reset link in the new email, choose a password; bank details can be changed
   again after 24 hours.
2. Check the audit log (`/admin/audit`, action `auth.account_recovered`) shows the event.
3. Log it below.

## Log

| Date | Seller (slug) | Old → new email (masked) | Checks 1-2-3 | By |
|---|---|---|---|---|
| | | | | |
