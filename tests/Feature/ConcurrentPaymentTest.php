<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentPaymentTest extends TestCase
{
    use DatabaseMigrations;

    public function test_simultaneous_payments_cannot_overpay_an_order(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Concurrent row-lock behavior requires MySQL.');
        }

        $cashiers = User::factory()->count(2)->create(['role' => 'cashier_bar']);
        foreach ($cashiers as $cashier) {
            CashSession::create([
                'opened_by' => $cashier->id,
                'opening_amount' => '0.00',
                'status' => 'open',
                'opened_at' => now(),
            ]);
        }
        $order = Order::create([
            'nombre_plato' => 'Concurrent payment test',
            'total' => '20.00',
            'metodo_pago' => 'Efectivo',
            'service_type' => 'takeaway',
            'status' => 'served',
        ]);

        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'casa-colonial-payment-'.bin2hex(random_bytes(8));
        mkdir($directory);

        $first = null;
        $second = null;
        $secondReadBeforeRelease = false;
        $releaseFile = $directory.DIRECTORY_SEPARATOR.'release-first';

        try {
            $first = $this->startWorker('first', $directory, $order->id, $cashiers[0]->id);
            $this->assertFileAppears(
                $directory.DIRECTORY_SEPARATOR.'first-read',
                $first,
                'The first payment worker did not reach the balance check.'
            );

            $second = $this->startWorker('second', $directory, $order->id, $cashiers[1]->id);
            $this->assertFileAppears(
                $directory.DIRECTORY_SEPARATOR.'second-transaction',
                $second,
                'The second payment worker did not begin its transaction.'
            );
            $secondReadBeforeRelease = $this->waitForFile(
                $directory.DIRECTORY_SEPARATOR.'second-read',
                2,
                $second
            );
        } finally {
            file_put_contents($releaseFile, 'release');

            foreach ([$first, $second] as $worker) {
                if ($worker instanceof Process && $worker->isRunning()) {
                    $worker->wait();
                }
            }

            foreach (['first-read', 'second-read', 'second-transaction', 'release-first'] as $file) {
                $path = $directory.DIRECTORY_SEPARATOR.$file;
                if (file_exists($path)) {
                    unlink($path);
                }
            }
            rmdir($directory);
        }

        $this->assertFalse($secondReadBeforeRelease, 'The second payment read the balance before the first transaction committed.');
        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertTrue($first->isSuccessful(), $first->getErrorOutput());
        $this->assertTrue($second->isSuccessful(), $second->getErrorOutput());

        $results = [trim($first->getOutput()), trim($second->getOutput())];
        sort($results);
        $this->assertSame(['accepted', 'rejected'], $results);

        $this->assertDatabaseCount('order_payments', 1);
        $this->assertSame('15.00', $order->payments()->sum('amount'));
    }

    private function startWorker(string $role, string $directory, int $orderId, int $userId): Process
    {
        $code = <<<'PHP'
require getcwd().'/vendor/autoload.php';

$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$role = getenv('PAYMENT_TEST_ROLE');
$directory = getenv('PAYMENT_TEST_DIRECTORY');
$releaseFile = $directory.DIRECTORY_SEPARATOR.'release-first';

Illuminate\Support\Facades\Event::listen(
    Illuminate\Database\Events\TransactionBeginning::class,
    static function () use ($role, $directory): void {
        if ($role === 'second') {
            file_put_contents($directory.DIRECTORY_SEPARATOR.'second-transaction', 'started');
        }
    }
);

Illuminate\Support\Facades\DB::listen(function (Illuminate\Database\Events\QueryExecuted $query) use ($role, $directory, $releaseFile): void {
    $sql = strtolower($query->sql);
    if (! str_contains($sql, 'sum(') || ! str_contains($sql, 'order_payments')) {
        return;
    }

    if ($role === 'first') {
        file_put_contents($directory.DIRECTORY_SEPARATOR.'first-read', 'ready');
        $deadline = microtime(true) + 15;
        while (! file_exists($releaseFile) && microtime(true) < $deadline) {
            usleep(10000);
        }
    } else {
        file_put_contents($directory.DIRECTORY_SEPARATOR.'second-read', 'ready');
    }
});

$user = App\Models\User::findOrFail((int) getenv('PAYMENT_TEST_USER'));
$order = App\Models\Order::findOrFail((int) getenv('PAYMENT_TEST_ORDER'));
$request = Illuminate\Http\Request::create(
    '/pos/orders/'.$order->id.'/payments',
    'POST',
    ['method' => 'cash', 'amount' => '15.00']
);
$request->setUserResolver(static fn () => $user);

try {
    app(App\Http\Controllers\Restaurant\PointOfSaleController::class)->storePayment($request, $order);
    fwrite(STDOUT, 'accepted');
} catch (Illuminate\Validation\ValidationException) {
    fwrite(STDOUT, 'rejected');
}
PHP;

        $worker = new Process([PHP_BINARY, '-r', $code], base_path(), [
            'PAYMENT_TEST_ROLE' => $role,
            'PAYMENT_TEST_DIRECTORY' => $directory,
            'PAYMENT_TEST_ORDER' => (string) $orderId,
            'PAYMENT_TEST_USER' => (string) $userId,
        ]);
        $worker->setTimeout(25);
        $worker->start();

        return $worker;
    }

    private function assertFileAppears(string $path, Process $worker, string $message): void
    {
        $this->assertTrue(
            $this->waitForFile($path, 20, $worker),
            $message.' '.$worker->getErrorOutput()
        );
    }

    private function waitForFile(string $path, int $timeoutSeconds, Process $worker): bool
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (! file_exists($path) && $worker->isRunning() && microtime(true) < $deadline) {
            usleep(10000);
        }

        return file_exists($path);
    }
}
