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
        $texts = $translations[$locale];

        return new Email()
            ->from($this->mailSender)
            ->to($user->getEmail())
            ->subject($texts['subject'])
            ->text($this->text($texts, $url))
            ->html($this->html($locale, $texts, $url));
    }

    /** @param AccountEmailTexts $texts */
    private function text(array $texts, string $url): string
    {
        return implode("\n\n", [$texts['title'], $texts['intro'], $url, $texts['expiry'], $texts['ignore']]);
    }

    /** @param AccountEmailTexts $texts */
    private function html(string $locale, array $texts, string $url): string
    {
        $url = $this->escape($url);
        $subject = $this->escape($texts['subject']);
        $title = $this->escape($texts['title']);
        $intro = $this->escape($texts['intro']);
        $button = $this->escape($texts['button']);
        $expiry = $this->escape($texts['expiry']);
        $ignore = $this->escape($texts['ignore']);
        $font = 'font-family: Arial, Helvetica, sans-serif;';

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
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="600">
                                <tr>
                                    <td align="left" style="{$font} font-size: 28px; font-weight: bold; color: #333333; padding-bottom: 20px;">
                                        {$title}
                                    </td>
                                </tr>
                                <tr>
                                    <td align="left" style="{$font} font-size: 16px; color: #333333; padding-bottom: 30px;">
                                        {$intro}
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="padding-top: 10px; padding-bottom: 30px;">
                                        <table role="presentation" border="0" cellpadding="0" cellspacing="0">
                                            <tr>
                                                <td align="center" bgcolor="#1976d2" style="padding: 12px 24px;">
                                                    <a href="{$url}" target="_blank" style="{$font} font-size: 16px; font-weight: bold; color: #ffffff; text-decoration: none;">{$button}</a>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                <tr>
                                    <td align="left" style="{$font} font-size: 14px; color: #666666; padding-bottom: 10px;">
                                        {$expiry}
                                    </td>
                                </tr>
                                <tr>
                                    <td align="left" style="{$font} font-size: 14px; color: #666666;">
                                        {$ignore}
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
