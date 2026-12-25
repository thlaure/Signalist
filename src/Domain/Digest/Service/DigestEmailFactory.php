<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use App\Domain\Privacy\Port\UnsubscribeLinkInterface;
use App\Entity\Organization;
use App\Entity\WeeklyDigest;

use function count;
use function sprintf;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;

final readonly class DigestEmailFactory
{
    private const int SUBJECT_TITLE_CHARACTERS = 60;

    private const array TEXTS = [
        'fr' => [
            'subject_one' => '1 article à lire : %2$s',
            'subject_many' => '%1$d articles à lire, dont : %2$s',
            'title_weekly' => 'Ta semaine en bref',
            'title_first' => 'Ton premier mail',
            'intro_weekly' => 'Voici ce que tes sources ont publié ces sept derniers jours.',
            'intro_first' => 'Voici ce que tes sources ont publié récemment. Le prochain arrive lundi.',
            'title_team' => 'La semaine de %s',
            'intro_team' => 'Voici ce que les sources de ton équipe ont publié récemment. Tout le monde reçoit le même mail.',
            'ai_notice' => 'Une IA écrit ces résumés. Elle peut se tromper : ouvre l’article pour vérifier.',
            'open' => 'Lire dans Signalist',
            'unsubscribe' => 'Ne plus recevoir ces mails',
            'no_summary' => 'Pas de résumé fiable pour celui-ci. Ouvre l’article pour le lire.',
        ],
        'en' => [
            'subject_one' => '1 article to read: %2$s',
            'subject_many' => '%1$d articles to read, including: %2$s',
            'title_weekly' => 'Your week in short',
            'title_first' => 'Your first email',
            'intro_weekly' => 'Here is what your sources published in the last seven days.',
            'intro_first' => 'Here is what your sources published recently. The next one arrives on Monday.',
            'title_team' => 'The week of %s',
            'intro_team' => 'Here is what the sources of your team published recently. Everyone gets the same email.',
            'ai_notice' => 'An AI writes these summaries. It can be wrong: open the article to check.',
            'open' => 'Read in Signalist',
            'unsubscribe' => 'Stop these emails',
            'no_summary' => 'No reliable summary for this one. Open the article to read it.',
        ],
    ];

    public function __construct(private Environment $twig, private UnsubscribeLinkInterface $unsubscribe, private string $frontendUrl, private string $mailSender)
    {
    }

    public function create(WeeklyDigest $digest): Email
    {
        $owner = $digest->getOwner();
        $locale = 'fr' === $owner->getLocale() ? 'fr' : 'en';
        $texts = self::TEXTS[$locale];
        $team = $digest->getOrganization();
        $context = [
            'locale' => $locale,
            'texts' => $texts,
            'title' => $team instanceof Organization ? sprintf($texts['title_team'], $team->getName()) : $texts['title_'.$digest->getKind()],
            'intro' => $team instanceof Organization ? $texts['intro_team'] : $texts['intro_'.$digest->getKind()],
            'items' => $digest->getItems(),
            'digestUrl' => rtrim($this->frontendUrl, '/').'/digests/'.$digest->getId()->toRfc4122(),
            'unsubscribeUrl' => $this->unsubscribe->pageUrl($owner),
        ];
        $email = new Email()
            ->from($this->sender())
            ->to($owner->getEmail())
            ->subject($this->subject($digest, $texts['subject_one'], $texts['subject_many']))
            ->html($this->twig->render('email/digest.html.twig', $context))
            ->text($this->twig->render('email/digest.txt.twig', $context));
        // One-click unsubscribe from the mail client (RFC 8058).
        $email->getHeaders()
            ->addTextHeader('List-Unsubscribe', '<'.$this->unsubscribe->oneClickUrl($owner).'>')
            ->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');

        return $email;
    }

    /** The setting is either a bare address or "Name <address>". */
    private function sender(): Address
    {
        $sender = Address::create($this->mailSender);

        return '' === $sender->getName() ? new Address($sender->getAddress(), 'Signalist') : $sender;
    }

    private function subject(WeeklyDigest $digest, string $one, string $many): string
    {
        $items = $digest->getItems();
        $title = $items[0]['title'] ?? '';
        $title = mb_strimwidth($title, 0, self::SUBJECT_TITLE_CHARACTERS, '…', 'UTF-8');

        $subject = sprintf(1 === count($items) ? $one : $many, count($items), $title);
        $team = $digest->getOrganization();

        return $team instanceof Organization ? '['.$team->getName().'] '.$subject : $subject;
    }
}
