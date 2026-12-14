<?php

namespace Tests\Feature\Logging;

use App\Bookings\BookingStatus;
use App\Logging\RedactLogs;
use App\Logging\RedactSensitiveData;
use App\Logging\UseJsonFormat;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;
use RuntimeException;
use Tests\Support\InteractsWithTenants;
use Tests\TestCase;

/**
 * F-009 A24.
 */
class StructuredLoggingTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_ac_a24_json_channel_is_the_default_and_formats_json_with_redaction(): void
    {
        $this->assertContains('json', config('logging.channels.stack.channels'));

        $logger = Log::channel('json');
        $handler = $logger->getLogger()->getHandlers()[0];

        $this->assertInstanceOf(JsonFormatter::class, $handler->getFormatter());
        $this->assertContains(RedactLogs::class, config('logging.channels.json.tap'));
        $this->assertNotEmpty(array_filter(
            $logger->getLogger()->getProcessors(),
            fn ($processor) => $processor instanceof RedactSensitiveData,
        ));
        $this->assertContains(UseJsonFormat::class, config('logging.channels.json.tap'));
    }

    public function test_ac_a24_secrets_are_redacted_and_phone_numbers_masked(): void
    {
        $record = (new RedactSensitiveData)(new LogRecord(
            datetime: new DateTimeImmutable,
            channel: 'test',
            level: Level::Info,
            message: 'Pesanan dari 081234567890 lewat https://rakyt.id/pesanan?token=abc123&x=1',
            context: [
                'password' => 'rahasia123',
                'reset_token' => 'tok',
                'booking' => ['access_token' => 'xyz', 'phone' => '+6281234567890'],
                'url' => 'https://rakyt.id/storage/org/a.jpg?expires=1&signature=deadbeef',
                'session_id' => 'sid-4f2a9c',
                'amount' => 1250000,
            ],
        ));

        $json = json_encode([$record->message, $record->context]);

        foreach (['rahasia123', '"tok"', 'xyz', 'abc123', 'deadbeef', 'sid-4f2a9c', '81234567890'] as $secret) {
            $this->assertStringNotContainsString($secret, $json, "[{$secret}] leaked into the log.");
        }
        $this->assertStringContainsString('+62812****890', $record->message);
        $this->assertSame('+62812****890', $record->context['booking']['phone']);
        $this->assertSame(1250000, $record->context['amount']);
    }

    public function test_r19_presigned_params_and_private_media_paths_are_redacted(): void
    {
        $record = $this->redact(
            'GET org/01h/evidence/01k/bukti.jpg via https://s3/bucket/org/01h/evidence/01k/bukti.jpg?X-Amz-Credential=AKIA%2F20261020&X-Amz-Signature=deadbeef&X-Amz-Security-Token=tok123',
            [
                'url' => 'https://s3/org/01h/payments/qris/img.png?X-Amz-Signature=cafe',
                'path' => 'org/01h/evidence/01k/bukti.jpg',
                'photo' => 'org/01h/trips/01t/foto.jpg',
            ],
        );

        $json = json_encode([$record->message, $record->context]);
        foreach (['deadbeef', 'tok123', 'AKIA', 'bukti.jpg', 'qris/img.png'] as $secret) {
            $this->assertStringNotContainsString($secret, $json, "[{$secret}] leaked into the log.");
        }
        // Public trip photos are not private media.
        $this->assertSame('org/01h/trips/01t/foto.jpg', $record->context['photo']);
    }

    public function test_ac_a24_exceptions_in_context_are_scrubbed(): void
    {
        $e = new RuntimeException('Gagal kirim WA ke 081234567890');
        $record = $this->redact($e->getMessage(), ['exception' => $e]);

        $json = json_encode([$record->message, $record->context]);
        $this->assertStringNotContainsString('81234567890', $json);
        $this->assertSame(RuntimeException::class, $record->context['exception']['class']);
        $this->assertStringContainsString('+62812****890', $record->context['exception']['message']);
    }

    public function test_ac_a24_real_database_errors_never_log_row_values(): void
    {
        $handler = new TestHandler;
        Log::channel('json')->getLogger()->pushHandler($handler);
        $existing = User::factory()->create(['email' => 'budi@contoh.id']);

        $failures = [
            // NOT NULL (23502): PostgreSQL's DETAIL repeats the whole row.
            fn () => DB::table('users')->insert(['name' => null, 'email' => 'x@contoh.id', 'password' => 'HASH-X', 'remember_token' => 'TOK-X']),
            // Unique (23505): DETAIL repeats the key value.
            fn () => DB::table('users')->insert(['name' => 'Budi Santoso', 'email' => $existing->email, 'password' => 'HASH-Y']),
        ];

        foreach ($failures as $insert) {
            try {
                DB::transaction($insert);
                $this->fail('The insert should fail.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('DETAIL', $e->getPrevious()->getMessage(), 'Fixture should carry a DETAIL line.');
                Log::channel('json')->error($e->getMessage(), ['exception' => $e]);
            }
        }

        $logged = json_encode(array_map(fn ($record) => [$record->message, $record->context], $handler->getRecords()));

        foreach (['HASH-X', 'HASH-Y', 'TOK-X', 'Failing row', 'DETAIL', 'budi@contoh.id', 'x@contoh.id', 'Budi Santoso'] as $leak) {
            $this->assertStringNotContainsString($leak, $logged, "[{$leak}] leaked into the log.");
        }
        $this->assertStringContainsString('SQLSTATE[23502]', $logged);
        $this->assertStringContainsString('SQLSTATE[23505]', $logged);
    }

    public function test_ac_a24_formatted_phone_numbers_are_masked_and_lookalike_keys_kept(): void
    {
        $record = $this->redact('Hubungi 0812-3456-7890 atau +62 812 3456 7890', ['passengers' => 4]);

        $this->assertStringNotContainsString('3456', $record->message);
        $this->assertSame(4, $record->context['passengers']);
    }

    public function test_ac_a24_models_are_logged_as_class_and_key_only(): void
    {
        $user = User::factory()->make(['id' => 42, 'name' => 'Budi Santoso', 'email' => 'budi@contoh.id']);

        $record = $this->redact('m', ['user' => $user, 'users' => collect([$user]), 'other' => new \stdClass]);
        $json = json_encode($record->context);

        $this->assertStringNotContainsString('Budi', $json);
        $this->assertStringNotContainsString('budi@contoh.id', $json);
        $this->assertSame(['model' => User::class, 'key' => 42], $record->context['user']);
        $this->assertSame([['model' => User::class, 'key' => 42]], $record->context['users']);
        $this->assertSame('[object stdClass]', $record->context['other']);
    }

    public function test_ac_a24_personal_fields_are_withheld_by_key(): void
    {
        $record = $this->redact('m', [
            'booking' => [
                'customer_name' => 'Siti Aminah',
                'email' => 'siti@contoh.id',
                'bank' => ['account_number' => '1234567890', 'account_holder' => 'Siti Aminah'],
                'phone' => '081234567890',
                'participants' => 2,
            ],
        ]);

        $this->assertStringNotContainsString('Siti', json_encode($record->context));
        $this->assertStringNotContainsString('1234567890', json_encode($record->context));
        $this->assertSame('[pii]', $record->context['booking']['customer_name']);
        $this->assertSame('+62812****890', $record->context['booking']['phone']);
        $this->assertSame(2, $record->context['booking']['participants']);
    }

    public function test_ac_a24_stack_traces_never_carry_argument_values(): void
    {
        $check = function (string $password): never {
            throw new RuntimeException('hash check failed');
        };

        try {
            $check('rahasia-di-trace');
        } catch (RuntimeException $e) {
            $record = $this->redact($e->getMessage(), ['exception' => $e]);
        }

        $this->assertStringNotContainsString('rahasia-di-trace', json_encode($record->context));
        $this->assertIsList($record->context['exception']['trace']);
    }

    public function test_r18_pii_keys_in_any_case_style_are_withheld_and_technical_names_kept(): void
    {
        $record = $this->redact('x', [
            'customerName' => 'Budi Santoso',
            'firstName' => 'Budi',
            'full-name' => 'Budi Santoso',
            'fullname' => 'Budi Santoso',
            'nama' => 'Budi',
            'bank_account' => '1234567890',
            'account_no' => '1234567890',
            'nomor_rekening' => '1234567890',
            'ktp_number' => '3171',
            'nik_number' => '3171',
            'to' => 'budi@example.com',
            'recipient' => 'budi@example.com',
            'queue_name' => 'default',
            'job_name' => 'GenerateTripPhotoVariants',
            'connection_name' => 'pgsql',
            'table_name' => 'bookings',
        ]);

        foreach (['customerName', 'firstName', 'full-name', 'fullname', 'nama', 'bank_account', 'account_no', 'nomor_rekening', 'ktp_number', 'nik_number', 'to', 'recipient'] as $key) {
            $this->assertSame(RedactSensitiveData::WITHHELD, $record->context[$key], $key);
        }

        $this->assertSame('default', $record->context['queue_name']);
        $this->assertSame('GenerateTripPhotoVariants', $record->context['job_name']);
        $this->assertSame('pgsql', $record->context['connection_name']);
        $this->assertSame('bookings', $record->context['table_name']);
    }

    public function test_r18_emails_in_values_are_withheld_keeping_the_domain(): void
    {
        $record = $this->redact('Reset sent to budi.s@example.com', ['note' => 'cc siti@rakyt.test please']);

        $this->assertSame('Reset sent to [pii]@example.com', $record->message);
        $this->assertSame('cc [pii]@rakyt.test please', $record->context['note']);
    }

    public function test_r18_paginators_resources_and_enums_log_without_attributes(): void
    {
        $user = User::factory()->make(['id' => 7, 'name' => 'Budi Santoso', 'email' => 'budi@example.com']);
        $paginator = new LengthAwarePaginator([$user], 1, 15);
        $resource = new JsonResource($user);

        $record = $this->redact('x', [
            'page' => $paginator,
            'resource' => $resource,
            'status' => BookingStatus::AwaitingPayment,
        ]);

        $this->assertSame([['model' => User::class, 'key' => 7]], $record->context['page']);
        $this->assertSame(['model' => User::class, 'key' => 7], $record->context['resource']);
        $this->assertSame('awaiting_payment', $record->context['status']);
        $this->assertStringNotContainsString('Budi', json_encode($record->context));
    }

    public function test_r21_more_secret_keys_and_bearer_values_are_redacted(): void
    {
        $record = $this->redact('Calling with Bearer abc.DEF-123_xyz', [
            'pwd' => 'x', 'pass' => 'x', 'pin' => '1234', 'otp' => '123456', 'credentials' => ['k' => 'v'],
            'private_key' => '-----BEGIN', 'privateKey' => '-----BEGIN', 'admin_pin' => '1',
            'header' => 'Bearer s3cr3t-value',
            // Not secrets: whole words that merely contain "pass" or "pin".
            'passenger_count' => 3, 'shipping' => 'free',
        ]);

        foreach (['pwd', 'pass', 'pin', 'otp', 'credentials', 'private_key', 'privateKey', 'admin_pin'] as $key) {
            $this->assertSame(RedactSensitiveData::REDACTED, $record->context[$key], $key);
        }

        $this->assertSame('Bearer [redacted]', $record->context['header']);
        $this->assertSame('Calling with Bearer [redacted]', $record->message);
        $this->assertSame(3, $record->context['passenger_count']);
        $this->assertSame('free', $record->context['shipping']);
    }

    public function test_r9_the_emergency_logger_redacts_too(): void
    {
        $path = storage_path('framework/testing/emergency-'.uniqid().'.log');
        config([
            'logging.channels.emergency.path' => $path,
            'logging.channels.broken' => ['driver' => 'no-such-driver'],
        ]);

        // A channel that cannot be built falls back to the emergency logger.
        Log::channel('broken')->warning('Login for 081234567890', ['password' => 'rahasia-darurat']);

        $written = (string) file_get_contents($path);
        @unlink($path);

        $this->assertStringContainsString('Login for', $written);
        $this->assertStringNotContainsString('rahasia-darurat', $written);
        $this->assertStringNotContainsString('081234567890', $written);
    }

    public function test_ac_a24_every_log_channel_redacts(): void
    {
        foreach (config('logging.channels') as $name => $channel) {
            // `emergency` is Laravel's fallback when a channel cannot be built; it takes no taps.
            if ($name === 'emergency' || $channel['driver'] === 'stack') {
                continue;
            }

            $this->assertContains(RedactLogs::class, $channel['tap'] ?? [], "Log channel [{$name}] must use the RedactLogs tap.");
        }
    }

    public function test_ac_a24_request_logs_carry_request_user_and_organization_ids(): void
    {
        [$a] = $this->createTenants();
        $handler = new TestHandler;
        Log::channel('json')->getLogger()->pushHandler($handler);

        Route::middleware(['web', 'auth'])->get('/test/log', function () {
            Log::channel('json')->info('halo');

            return Context::all();
        });

        $context = $this->actingAsTenant($a)->getJson('/test/log')->assertOk()->json();

        $this->assertNotEmpty($context['request_id']);
        $this->assertSame($a->owner->id, $context['user_id']);
        $this->assertSame($a->id(), $context['organization_id']);

        $extra = $handler->getRecords()[0]->extra;
        $this->assertSame($context['request_id'], $extra['request_id']);
        $this->assertSame($a->id(), $extra['organization_id']);
    }

    public function test_guest_requests_have_a_request_id_but_no_user(): void
    {
        Route::middleware('web')->get('/test/log-guest', fn () => Context::all());

        $context = $this->getJson('/test/log-guest')->json();

        $this->assertNotEmpty($context['request_id']);
        $this->assertArrayNotHasKey('user_id', $context);
        $this->assertInstanceOf(User::class, User::factory()->make());
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function redact(string $message, array $context): LogRecord
    {
        return (new RedactSensitiveData)(new LogRecord(
            datetime: new DateTimeImmutable,
            channel: 'test',
            level: Level::Error,
            message: $message,
            context: $context,
        ));
    }
}
