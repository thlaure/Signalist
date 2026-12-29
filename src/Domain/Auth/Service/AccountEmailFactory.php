<?php

declare(strict_types=1);

namespace App\Domain\Auth\Service;

use App\Entity\User;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;

use Symfony\Component\Mime\Email;

/**
 * Builds the account emails: a title, a sentence, one button and two notes.
 *
 * @phpstan-type AccountEmailTexts array{subject: string, title: string, intro: string, button: string, expiry: string, ignore: string}
 */
final readonly class AccountEmailFactory
{
    public function __construct(private string $mailSender)
    {
    }

    /** @param array{en: AccountEmailTexts, fr: AccountEmailTexts} $translations */
    public function create(User $user, array $translations, string $url): Email
    {
        $locale = 'fr' === $user->getLocale() ? 'fr' : 'en';

        return $this->build($user->getEmail(), $locale, $translations[$locale], $url);
    }

    /**
     * For someone who may not have an account yet.
     *
     * @param AccountEmailTexts $texts
     * @param array{label: string, url: string}|null $note a last link
     */
    public function build(string $recipient, string $locale, array $texts, string $url, ?array $note = null): Email
    {
        return new Email()
            ->from($this->mailSender)
            ->to($recipient)
            ->subject($texts['subject'])
            ->text($this->text($texts, $url).(null === $note ? '' : "\n\n".$note['label'].' '.$note['url']))
            ->html($this->html($locale, $texts, $url, $note));
    }

    /** @param AccountEmailTexts $texts */
    private function text(array $texts, string $url): string
    {
        return implode("\n\n", [$texts['title'], $texts['intro'], $url, $texts['expiry'], $texts['ignore']]);
    }

    /**
     * @param AccountEmailTexts $texts
     * @param array{label: string, url: string}|null $note
     */
    private function html(string $locale, array $texts, string $url, ?array $note): string
    {
        $url = $this->escape($url);
        $subject = $this->escape($texts['subject']);
        $title = $this->escape($texts['title']);
        $intro = $this->escape($texts['intro']);
        $button = $this->escape($texts['button']);
        $expiry = $this->escape($texts['expiry']);
        $ignore = $this->escape($texts['ignore']);
        $font = 'font-family: Arial, Helvetica, sans-serif;';
        $link = null === $note ? '' : '<br /><a href="'.$this->escape($note['url']).'" style="color: #52606d;">'.$this->escape($note['label']).'</a>';

        return <<<HTML
            <!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
            <html xmlns="http://www.w3.org/1999/xhtml" lang="{$locale}">
            <head>
                <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
                <meta name="viewport" content="width=device-width, initial-scale=1.0" />
                <title>{$subject}</title>
            </head>
            <body style="margin: 0; padding: 0;" bgcolor="#ffffff">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                    <tr>
                        <td align="center" style="padding: 40px 20px;">
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px;">
                                <tr>
                                    <td align="left" style="{$font} font-size: 24px; line-height: 32px; font-weight: bold; color: #1f2933; padding-bottom: 12px;">
                                        {$title}
                                    </td>
                                </tr>
                                <tr>
                                    <td align="left" style="{$font} font-size: 16px; line-height: 24px; color: #1f2933; padding-bottom: 24px;">
                                        {$intro}
                                    </td>
                                </tr>
                                <tr>
                                    <td align="left" style="padding-bottom: 24px;">
                                        <table role="presentation" border="0" cellpadding="0" cellspacing="0">
                                            <tr>
                                                <td align="center" bgcolor="#4f46e5" style="border-radius: 8px;">
                                                    <a href="{$url}" target="_blank" style="{$font} display: inline-block; padding: 12px 24px; font-size: 16px; font-weight: bold; color: #ffffff; text-decoration: none;">{$button}</a>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                <tr>
                                    <td align="left" style="{$font} font-size: 14px; line-height: 22px; color: #52606d; padding-bottom: 8px;">
                                        {$expiry}
                                    </td>
                                </tr>
                                <tr>
                                    <td align="left" style="{$font} font-size: 14px; line-height: 22px; color: #52606d;">
                                        {$ignore}{$link}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </body>
            </html>
            HTML;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
