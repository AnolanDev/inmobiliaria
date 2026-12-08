<?php

namespace App\Support;

/**
 * A wa.me link that opens a chat with a prefilled message. The number is
 * stored as +57 and ten digits (ColombianPhone); wa.me wants the digits only.
 */
final class WhatsAppLink
{
    public static function to(string $storedNumber, string $message): string
    {
        $digits = (string) preg_replace('/\D/', '', $storedNumber);

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}
