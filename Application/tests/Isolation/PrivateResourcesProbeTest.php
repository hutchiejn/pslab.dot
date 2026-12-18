<?php

namespace Tests\Isolation;

use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

final class PrivateResourcesProbeTest extends TestCase
{
    public function test_guest_credentials_session_and_delivery_remain_synthetic(): void
    {
        foreach (['AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'STRIPE_SECRET', 'STRIPE_WEBHOOK_SECRET', 'BINANCE_API_KEY',
            'BYBIT_API_KEY', 'TELEGRAM_BOT_TOKEN', 'TELEGRAM_WEBHOOK_SECRET', 'MAIL_PASSWORD', 'GOOGLE_CLIENT_SECRET'] as $name) {
            $this->assertFalse(getenv($name), $name);
        }
        $this->assertFalse(is_file(base_path('.env')));
        $this->assertFalse(is_file(base_path('.env.testing')));
        $this->assertFalse($this->app->configurationIsCached());
        $this->assertFalse(config('services.telegram.enabled'));
        $this->assertNull(config('services.telegram.token'));
        $this->assertNull(config('services.ses.secret'));
        $this->assertNull(config('services.google.client_secret'));

        $user = new User(['email' => 'synthetic-user@example.invalid']);
        $user->id = 1;
        $this->actingAs($user);
        $this->assertSame($user, auth()->user());
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('pslab_synthetic_session', config('session.cookie'));
        $this->assertNull(config('session.domain'));
        session()->put('boundary', 'synthetic');
        $this->assertSame('synthetic', session()->get('boundary'));

        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        Mail::raw('Synthetic receipt', static fn ($message) => $message->to('receiver@example.invalid')->subject('Synthetic probe'));
        $this->assertCount(1, $transport->messages());
        $this->assertSame('receiver@example.invalid', $transport->messages()->first()->getEnvelope()->getRecipients()[0]->getAddress());
        Notification::fake();
        $notice = new SyntheticBoundaryNotification();
        Notification::send($user, $notice);
        Notification::assertSentTo($user, SyntheticBoundaryNotification::class);
        $this->assertInstanceOf(NullBroadcaster::class, Broadcast::connection());
        $this->assertSame('stderr', config('logging.default'));
        $this->assertNull(config('logging.channels.slack'));

        $this->expectException(InvalidArgumentException::class);
        Mail::mailer('smtp');
    }

    public function test_storage_operations_use_guest_paths_and_explicit_doubles(): void
    {
        $root = PHP_OS_FAMILY === 'Linux' ? dirname(base_path()).'/' : 'C:/pslab-test/';
        $files = ['direct' => 'tmp/boundary.txt', 'local' => 'private-boundary.txt', 'public' => 'public-boundary.txt'];
        foreach ($files as $name => $path) {
            $disk = Storage::disk($name);
            $testPath = $disk->path($path);
            $this->assertStringStartsWith($root, str_replace('\\', '/', $testPath));
            $this->assertTrue($disk->put($path, 'synthetic data'));
            $this->assertSame('synthetic data', $disk->get($path));
            $this->assertTrue($disk->delete($path));
            $this->assertFileDoesNotExist($testPath);
        }

        try {
            Storage::disk('s3');
            $this->fail('An unapproved remote disk was selected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('does not have a configured driver', $exception->getMessage());
        }
        $fake = Storage::fake('s3');
        $this->assertStringStartsWith($root.'Application/storage/', str_replace('\\', '/', $fake->path('fixture.txt')));
        $this->assertTrue(Storage::disk('s3')->put('fixture.txt', 'synthetic object'));
        $this->assertSame('synthetic object', Storage::disk('s3')->get('fixture.txt'));
        $this->assertTrue(Storage::disk('s3')->delete('fixture.txt'));
    }
}

final class SyntheticBoundaryNotification extends BaseNotification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }
}
