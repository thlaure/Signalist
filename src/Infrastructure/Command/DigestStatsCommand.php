<?php

declare(strict_types=1);

namespace App\Infrastructure\Command;

use App\Domain\Digest\Service\DigestStats;

use function is_numeric;
use function sprintf;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:digest:stats', description: 'Show, for each week, how many articles were read and found useful.')]
final class DigestStatsCommand extends Command
{
    public function __construct(private readonly DigestStats $stats)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('weeks', null, InputOption::VALUE_REQUIRED, 'How many weeks to show.', '8');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $weeks = $input->getOption('weeks');
        $rows = $this->stats->weekly(is_numeric($weeks) ? max(1, (int) $weeks) : 8);
        new SymfonyStyle($input, $output)->table(
            ['Week of', 'Emails', 'Articles', 'Read', 'Rated', 'Useful, of those rated'],
            array_map(static fn (array $row): array => [
                $row['week'], $row['emails'], $row['articles'],
                self::share($row['read'], $row['articles']),
                self::share($row['useful'] + $row['useless'], $row['articles']),
                self::share($row['useful'], $row['useful'] + $row['useless']),
            ], $rows),
        );

        return Command::SUCCESS;
    }

    private static function share(int $part, int $total): string
    {
        return 0 === $total ? '-' : sprintf('%d (%d%%)', $part, (int) round(100 * $part / $total));
    }
}
