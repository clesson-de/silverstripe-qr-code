<?php

declare(strict_types=1);

namespace Clesson\QrCode\Task;

use Clesson\QrCode\Model\QRCodeVisit;
use SilverStripe\Dev\BuildTask;
use SilverStripe\ORM\FieldType\DBDatetime;
use Symfony\Component\Console\Input\InputInterface;
use SilverStripe\PolyExecution\PolyOutput;

/**
 * Deletes tracked QR visits older than the configured 90-day retention period.
 *
 * @package Clesson\QrCode
 * @subpackage Task
 */
final class CleanupQRCodeVisitsTask extends BuildTask
{
    protected string $title = 'Delete expired QR code visit logs';

    protected static string $description = 'Delete tracked QR code visit logs older than 90 days.';

    /** Removes expired visitor metadata when invoked by the daily project schedule. */
    protected function execute(InputInterface $input, PolyOutput $output): int
    {
        $cutoff = (new \DateTimeImmutable((string) DBDatetime::now()->getValue()))
            ->modify('-90 days')
            ->format('Y-m-d H:i:s');
        $expired = QRCodeVisit::get()->filter('VisitedAt:LessThan', $cutoff);
        $count = $expired->count();
        $expired->removeAll();
        $output->writeln(sprintf('Deleted %d expired QR code visit log(s).', $count));
        return 0;
    }
}
