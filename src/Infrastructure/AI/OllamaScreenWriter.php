<?php

declare(strict_types=1);

namespace App\Infrastructure\AI;

use App\Domain\Screen\Port\ScreenWriterInterface;
use RuntimeException;

use function sprintf;

/**
 * Local inference only. The prompt holds the request and the code of the screen, never an article.
 * The contract below is the one that frontend/public/screen.js runs: change both together.
 */
final readonly class OllamaScreenWriter implements ScreenWriterInterface
{
    /** A cold model takes about 20 seconds to load, then a screen takes a few seconds. */
    private const int SECONDS = 120;

    private const int MAX_CODE_LENGTH = 8000;

    private const string CONTRACT = <<<'TXT'
        You change one screen of a reading app for one person. You get the current code and what they ask, in French or English. Answer with the complete new code only, in one js block.

        The code is the body of this plain JavaScript function. It returns the elements to show, and it runs again after each update().
        function view({ articles, state, update, el, link, groupBy, openMail })
        - articles: list, newest first, of { title, source, summary, date: "2026-12-21", dateText, mail, mailTitle, team, url }. One item is one article. "source" is the name of the site it comes from. "mail" is the id of the email it was in, "mailTitle" the title of that email. "team" is the name of the team that shares it, or null for a personal one.
        - groupBy(list, (a) => key): list of { key, items }.
        - link(a): the title of the article as a link. Always use it for titles.
        - openMail(a.mail): opens the whole email. Only call it from a button.
        - el(tag, props, ...children): one element. Props: class, style (a string), type, value, checked, placeholder, onclick, oninput, onchange. Children: texts, elements or lists.
        - state: what this person changed on the screen, kept between visits, {} at first, so each value is undefined at first. update({ name: value }) changes it and shows the screen again.
        Classes: card (a framed block), row (elements side by side), bar (a chart bar without text, one per line under its label: el('div', { class: 'bar', style: 'width: 40%' })), mark (a highlighted block). The current text size is 1em: bigger is 1.25em or more. The label of a button says what a click will do. Colors: var(--primary), var(--muted), var(--border).
        Rules: do what they ask, visibly, and keep the rest of the current code: what they add goes above or beside the list, and all the articles stay. When they no longer want something, remove it at once, without adding a setting. Compare names in lower case. Never invent content. There is no document, window, network or library: only el() makes elements. Texts you add are in the language they use.
        TXT;

    private const string ORIGINAL = <<<'JS'
        return groupBy(articles, (a) => a.mail).map(({ key, items }) =>
          el('section', { class: 'card' },
            el('h3', {}, items[0].mailTitle),
            items.map((a) => el('article', {},
              link(a),
              el('small', {}, a.source),
              el('p', {}, a.summary)
            )),
            el('button', { onclick: () => openMail(key) }, '%s')
          )
        );
        JS;

    private const array EXAMPLES = [
        [
            'locale' => 'fr',
            'request' => 'Range par site, avec le nombre d’articles',
            'code' => <<<'JS'
                return groupBy(articles, (a) => a.source).map(({ key, items }) =>
                  el('section', { class: 'card' },
                    el('h3', {}, key + ' (' + items.length + ')'),
                    items.map((a) => el('article', {},
                      link(a),
                      el('small', {}, a.dateText),
                      el('p', {}, a.summary)
                    ))
                  )
                );
                JS,
        ],
        [
            'locale' => 'en',
            'request' => 'Let me hide the articles I have read',
            'code' => <<<'JS'
                const read = state.read ?? [];
                const toggle = (a) => update({ read: read.includes(a.url) ? read.filter((url) => url !== a.url) : [...read, a.url] });
                const shown = state.showRead ? articles : articles.filter((a) => !read.includes(a.url));

                return [
                  el('label', { class: 'row' },
                    el('input', { type: 'checkbox', checked: state.showRead, onchange: () => update({ showRead: !state.showRead }) }),
                    'Show the ' + read.length + ' articles I have read'
                  ),
                  groupBy(shown, (a) => a.mail).map(({ key, items }) =>
                    el('section', { class: 'card' },
                      el('h3', {}, items[0].mailTitle),
                      items.map((a) => el('article', {},
                        link(a),
                        el('small', {}, a.source),
                        el('p', {}, a.summary),
                        el('button', { onclick: () => toggle(a) }, read.includes(a.url) ? 'Not read' : 'Read')
                      )),
                      el('button', { onclick: () => openMail(key) }, 'Read the email')
                    )
                  )
                ];
                JS,
        ],
        [
            'locale' => 'fr',
            'request' => 'Un tableau trié par titre, sans les résumés',
            'code' => <<<'JS'
                const sorted = [...articles].sort((a, b) => a.title.localeCompare(b.title));

                return el('table', {},
                  el('tr', {}, el('th', {}, 'Titre'), el('th', {}, 'Site'), el('th', {}, 'Date')),
                  sorted.map((a) => el('tr', {}, el('td', {}, link(a)), el('td', {}, a.source), el('td', {}, a.dateText)))
                );
                JS,
        ],
    ];

    public function __construct(private OllamaChat $chat)
    {
    }

    public function configured(): bool
    {
        return $this->chat->configured();
    }

    public function write(string $request, ?string $base, string $locale, ?array $broken = null): string
    {
        $messages = [['role' => 'system', 'content' => self::CONTRACT]];

        foreach (self::EXAMPLES as $example) {
            $messages[] = $this->question($this->original($example['locale']), $example['request'], $example['locale']);
            $messages[] = $this->answer($example['code']);
        }
        $messages[] = $this->question($base ?? $this->original($locale), $request, $locale);

        if (null !== $broken) {
            $messages[] = $this->answer($broken['code']);
            $messages[] = ['role' => 'user', 'content' => "It fails: {$broken['error']}\nAnswer with the complete corrected code only."];
        }

        return $this->extractCode($this->chat->ask($messages, ['temperature' => 0.1, 'num_predict' => 2000, 'num_ctx' => 8192], self::SECONDS));
    }

    private function original(string $locale): string
    {
        return sprintf(self::ORIGINAL, 'fr' === $locale ? 'Lire le mail' : 'Read the email');
    }

    /** @return array{role: string, content: string} */
    private function question(string $code, string $request, string $locale): array
    {
        $language = 'fr' === $locale ? 'French' : 'English';

        return ['role' => 'user', 'content' => "Current code:\n```js\n{$code}\n```\nThey ask, in {$language}: {$request}"];
    }

    /** @return array{role: string, content: string} */
    private function answer(string $code): array
    {
        return ['role' => 'assistant', 'content' => "```js\n{$code}\n```"];
    }

    private function extractCode(string $answer): string
    {
        $code = trim(1 === preg_match('/```\w*\R(.*?)```/s', $answer, $matches) ? $matches[1] : $answer);

        // An answer that stops in the middle still holds its opening mark.
        if (str_contains($code, '```') || !str_contains($code, 'return') || mb_strlen($code) > self::MAX_CODE_LENGTH) {
            throw new RuntimeException('Invalid screen inference response.');
        }

        return $code;
    }
}
