<?php

namespace Tests\Feature\Deployment;

use Dotenv\Dotenv;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Tests\TestCase;

final class SharedHostingProfileTest extends TestCase
{
    public function test_installation_profile_uses_sqlite_and_an_inline_queue(): void
    {
        $profile = Dotenv::parse(file_get_contents(base_path('.env.example')));

        self::assertSame('sqlite', $profile['DB_CONNECTION']);
        self::assertSame('database', $profile['SESSION_DRIVER']);
        self::assertSame('database', $profile['CACHE_STORE']);
        self::assertSame('sync', $profile['QUEUE_CONNECTION']);
    }

    public function test_sqlite_write_transactions_reserve_the_writer_and_have_a_bounded_wait(): void
    {
        $connection = DB::connection('sqlite');

        self::assertSame('IMMEDIATE', $connection->getConfig('transaction_mode'));
        self::assertSame(5000, (int) $connection->selectOne('PRAGMA busy_timeout')->timeout);
    }

    public function test_production_routes_can_be_cached_without_merging_reports_and_complaints(): void
    {
        $routes = $this->app->make(Router::class)->getRoutes()->compile()['attributes'];
        $report = $routes['audience.employer.reports'];
        $complaint = $routes['audience.employer.reports.store'];

        self::assertSame('api/v1/employer/reports', $report['uri']);
        self::assertSame($report['uri'], $complaint['uri']);
        self::assertSame(['GET', 'HEAD'], $report['methods']);
        self::assertSame(['POST'], $complaint['methods']);
    }

    public function test_synchronous_smtp_uses_a_bounded_socket_timeout(): void
    {
        $timeout = config('mail.mailers.smtp.timeout');
        self::assertIsInt($timeout);
        self::assertGreaterThan(0, $timeout);

        config(['mail.mailers.smtp.url' => null, 'mail.mailers.smtp.scheme' => 'smtp']);
        $transport = Mail::mailer('smtp')->getSymfonyTransport();
        self::assertInstanceOf(EsmtpTransport::class, $transport);
        $stream = $transport->getStream();
        self::assertInstanceOf(SocketStream::class, $stream);
        self::assertSame((float) $timeout, $stream->getTimeout());
    }
}
