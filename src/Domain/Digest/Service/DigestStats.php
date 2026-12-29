<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use Doctrine\DBAL\Connection;

/** Whether the emails are worth reading, week after week. Totals only: nobody is named, nothing leaves the server. */
final readonly class DigestStats
{
    public function __construct(private Connection $connection)
    {
    }

    /** @return list<array{week: string, emails: int, articles: int, read: int, useful: int, useless: int}> newest first */
    public function weekly(int $weeks): array
    {
        /** @var list<array{week: string, emails: int, articles: int, read: int, useful: int, useless: int}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT to_char(date_trunc('week', sent_at), 'YYYY-MM-DD') AS week, COUNT(*) AS emails,
                SUM(json_array_length(items)) AS articles, SUM(json_array_length(read_urls)) AS read,
                SUM(json_array_length(useful_urls)) AS useful, SUM(json_array_length(useless_urls)) AS useless
            FROM weekly_digest WHERE status = 'sent'
            GROUP BY date_trunc('week', sent_at) ORDER BY date_trunc('week', sent_at) DESC LIMIT :weeks
            SQL, ['weeks' => $weeks]);

        return $rows;
    }
}
