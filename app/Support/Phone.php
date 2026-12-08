<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/** Numéros de téléphone saisis dans les formulaires (réservations d'huile…), mis au format international pour Brevo. */
class Phone
{
    /** Pays essayés, dans l'ordre, pour un numéro écrit sans indicatif. */
    private const REGIONS = ['FR', 'GP', 'MQ', 'GF', 'RE', 'YT', 'PM', 'BL', 'MF'];

    /**
     * Format international E.164, celui qu'attend Brevo (attribut SMS).
     * 06 12 34 56 78, 6.12.34.56.78, +33 (0)6 12 34 56 78, 0033 6… → +33612345678 ; +32 470 12 34 56 → +32470123456.
     * Null si le champ est vide ou si le numéro n'existe pas (libphonenumber, métadonnées de Google).
     */
    public static function normalize(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }

        $util = PhoneNumberUtil::getInstance();
        // France d'abord, puis l'outre-mer (0690… Guadeloupe, 0696… Martinique, 0694… Guyane, 0692… Réunion, 0639… Mayotte),
        // dont les numéros s'écrivent aussi avec un 0 mais ont leur propre indicatif. Un numéro écrit avec + ou 00 garde le sien.
        foreach (self::REGIONS as $region) {
            try {
                // « (0) » après l'indicatif, souvent recopié : +33 (0)6…
                $number = $util->parse(str_replace('(0)', '', $phone), $region);
            } catch (NumberParseException) {
                return null;
            }
            if ($util->isValidNumber($number)) {
                return $util->format($number, PhoneNumberFormat::E164);
            }
        }

        return null;
    }
}
