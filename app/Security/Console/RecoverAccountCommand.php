<?php

namespace App\Security\Console;

use App\Audit\Actor;
use App\Audit\AuditAction;
use App\Audit\AuditLog;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Notifications\Auth\EmailChangedNotification;
use App\Tenancy\Middleware\ResolveCurrentOrganization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Staff-assisted account recovery for a seller who lost their sign-in email
 * (F-009 B11c, ADR-0018). The only way staff recover an account — never ad-hoc
 * SQL — and only after the identity checks in docs/operations/account-recovery.md.
 *
 * In one transaction: the new email is set and marked verified (staff checked
 * it), the password is replaced by a random one so every session and
 * remember-me cookie stops working, and `auth.account_recovered` is audited
 * with actor `rakyt_staff:<name>`. That audit event also opens the 24-hour
 * block on payment-instruction changes (PaymentInstructionLock). Then a reset
 * link goes to the new email, and the old address is told.
 */
class RecoverAccountCommand extends Command
{
    protected $signature = 'account:recover
        {email : The seller\'s current sign-in email}
        {new-email : The verified new sign-in email}
        {--staff= : Name of the Rakyt staff member doing the recovery}
        {--force : Skip the confirmation prompt}';

    protected $description = 'Staff-assisted recovery: move a seller to a new verified email and send a reset link (F-009 B11c).';

    public function handle(AuditLog $audit): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $newEmail = mb_strtolower(trim((string) $this->argument('new-email')));
        $staff = trim((string) $this->option('staff'));

        if ($staff === '') {
            $this->error('Name the staff member doing the recovery with --staff="Nama".');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("No account found with email {$email}.");

            return self::FAILURE;
        }

        if ($user->is_platform_admin) {
            $this->error('The platform admin is not recovered this way (F-010).');

            return self::FAILURE;
        }

        if (ResolveCurrentOrganization::membershipOf($user) === null) {
            $this->error("{$email} has no organization yet; they can simply sign up again.");

            return self::FAILURE;
        }

        $validator = Validator::make(['email' => $newEmail], [
            'email' => ['required', 'string', 'email', 'max:255', RegisterRequest::unusedEmail($user)],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first('email'));

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Move {$email} to {$newEmail}, sign out every session and send a reset link?")) {
            $this->warn('Nothing was changed.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $email, $newEmail, $staff, $audit) {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            $user->email = $newEmail;
            $user->password = Str::random(64);
            $user->setRememberToken(Str::random(60));
            $user->forceFill(['email_verified_at' => now()])->save();

            $audit->record(
                AuditAction::AuthAccountRecovered,
                $user,
                ['email' => $email],
                ['email' => $newEmail],
                Actor::rakytStaff($staff),
            );
        });

        Password::broker()->sendResetLink(['email' => $newEmail]);
        Notification::route('mail', $email)->notify(new EmailChangedNotification(EmailChangedNotification::mask($newEmail)));

        $this->info("Recovered: {$email} → {$newEmail}. Every session is signed out and a reset link was sent to the new email.");
        $this->line('Payment-instruction changes stay blocked for '.config('rakyt.media.payment_change_block_hours').' hours.');

        return self::SUCCESS;
    }
}
