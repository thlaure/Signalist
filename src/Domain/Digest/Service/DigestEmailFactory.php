<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use App\Domain\Digest\Handler\MailThemeHandler;
use App\Domain\Digest\Port\RatingLinkInterface;
use App\Domain\Privacy\Port\UnsubscribeLinkInterface;
use App\Entity\MailTheme;
use App\Entity\Organization;
use App\Entity\User;
use App\Entity\WeeklyDigest;

use function count;
use function sprintf;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;

final readonly class DigestEmailFactory
{
    private const int SUBJECT_TITLE_CHARACTERS = 60;

    private const array DAYS = [
        'fr' => [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'],
        'en' => [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
    ];

    private const array TEXTS = [
        'fr' => [
            'subject_one' => '1 article à lire : %2$s',
            'subject_many' => '%1$d articles à lire, dont : %2$s',
            'title_weekly' => 'Tes articles de la semaine',
            'title_first' => 'Ton premier mail',
            'intro_weekly' => '',
            'intro_first' => 'Les derniers articles de tes sites. Le prochain mail arrive %s.',
            'title_team' => '%s : les articles de la semaine',
            'intro_team' => '',
            'ai_notice' => 'Résumés écrits par une IA, qui peut se tromper.',
            'open' => 'Lire dans Signalist',
            'read' => 'Lire l’article',
            'unsubscribe' => 'Arrêter les mails',
            'no_summary' => 'Pas de résumé pour cet article.',
            'useful' => 'Utile',
            'useless' => 'Pas pour moi',
            'samples' => [
                ['source' => 'Le Carnet', 'title' => 'La bibliothèque ouvre le dimanche', 'summary' => 'À partir de mars, la bibliothèque ouvre aussi le dimanche après-midi. L’essai dure six mois.'],
                ['source' => 'Atelier Nord', 'title' => 'Réparer un vélo sans outil', 'summary' => 'Trois pannes courantes se règlent à la main. L’article montre comment, photos à l’appui.'],
            ],
        ],
        'en' => [
            'subject_one' => '1 article to read: %2$s',
            'subject_many' => '%1$d articles to read, including: %2$s',
            'title_weekly' => 'Your articles this week',
            'title_first' => 'Your first email',
            'intro_weekly' => '',
            'intro_first' => 'The latest articles from your sites. The next email arrives on %s.',
            'title_team' => '%s: this week’s articles',
            'intro_team' => '',
            'ai_notice' => 'Summaries written by AI, which can make mistakes.',
            'open' => 'Read in Signalist',
            'read' => 'Read article',
            'unsubscribe' => 'Stop the emails',
            'no_summary' => 'No summary for this article.',
            'useful' => 'Useful',
            'useless' => 'Not for me',
            'samples' => [
                ['source' => 'The Notebook', 'title' => 'The library opens on Sundays', 'summary' => 'From March, the library also opens on Sunday afternoons. The trial lasts six months.'],
                ['source' => 'North Workshop', 'title' => 'Fixing a bike without tools', 'summary' => 'Three common problems can be fixed by hand. The article shows how, with photos.'],
            ],
        ],
    ];

    public function __construct(private Environment $twig, private UnsubscribeLinkInterface $unsubscribe, private RatingLinkInterface $ratings, private MailThemeHandler $themes, private string $frontendUrl, private string $mailSender)
    {
    }

    public function create(WeeklyDigest $digest): Email
    {
        $owner = $digest->getOwner();
        $team = $digest->getOrganization();
        $theme = $this->themes->get($owner, $team);
        $texts = $this->texts($owner);
        $items = array_map(fn (int $position, array $item): array => [...$item, 'usefulUrl' => $this->ratings->url($digest, $position, true), 'uselessUrl' => $this->ratings->url($digest, $position, false)], array_keys($digest->getItems()), $digest->getItems());
        $context = $this->context($owner, $team, $digest->getKind(), $items, $theme, '/digests/'.$digest->getId()->toRfc4122());
        $email = new Email()
            ->from($this->sender())
            ->to($owner->getEmail())
            ->subject($this->subject($digest, $texts['subject_one'], $texts['subject_many']))
            ->html($this->twig->render('email/digest.html.twig', ['logo' => null === $theme->getLogo() ? null : 'cid:logo'] + $context))
            ->text($this->twig->render('email/digest.txt.twig', $context));

        if (null !== $theme->getLogo()) {
            [$head, $data] = explode(',', $theme->getLogo(), 2);
            $email->embed((string) base64_decode($data, true), 'logo', substr($head, 5, -7));
        }
        // One-click unsubscribe from the mail client (RFC 8058).
        $email->getHeaders()
            ->addTextHeader('List-Unsubscribe', '<'.$this->unsubscribe->oneClickUrl($owner).'>')
            ->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');

        return $email;
    }

    public function preview(User $user, MailTheme $theme, ?Organization $team = null): string
    {
        $items = array_map(static fn (array $sample): array => ['title' => $sample['title'], 'url' => '#', 'source' => $sample['source'], 'summary' => $sample['summary'], 'usefulUrl' => '#', 'uselessUrl' => '#'], $this->texts($user)['samples']);

        return $this->twig->render('email/digest.html.twig', ['logo' => $theme->getLogo(), 'unsubscribeUrl' => '#', 'digestUrl' => '#'] + $this->context($user, $team, WeeklyDigest::KIND_WEEKLY, $items, $theme, '/digests'));
    }

    /**
     * @param list<array{title: string, url: string, source: string, summary: string, usefulUrl: string, uselessUrl: string}> $items
     *
     * @return array<string, mixed>
     */
    private function context(User $owner, ?Organization $team, string $kind, array $items, MailTheme $theme, string $path): array
    {
        $texts = $this->texts($owner);

        return [
            'locale' => $owner->getLocale(),
            'texts' => $texts,
            'title' => $team instanceof Organization ? sprintf($texts['title_team'], $team->getName()) : $texts['title_'.$kind],
            'intro' => $team instanceof Organization ? $texts['intro_team'] : sprintf(WeeklyDigest::KIND_FIRST === $kind ? $texts['intro_first'] : $texts['intro_weekly'], self::DAYS['fr' === $owner->getLocale() ? 'fr' : 'en'][$owner->getSchedule()->getDay()]),
            'items' => $items,
            'style' => $theme->getStyle(),
            'colors' => MailColors::from($theme->getColor()),
            'brand' => $theme->getName(),
            'digestUrl' => rtrim($this->frontendUrl, '/').$path,
            'unsubscribeUrl' => $this->unsubscribe->pageUrl($owner),
        ];
    }

    /** @return value-of<self::TEXTS> */
    private function texts(User $user): array
    {
        return self::TEXTS['fr' === $user->getLocale() ? 'fr' : 'en'];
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
