<?php

declare(strict_types=1);

namespace EugeneErg\AmazonIcuI18nTranslator;

/**
 * How formal the translation is, for the target languages that tell; the others are translated as usual.
 */
enum Formality: string
{
    case Formal = 'FORMAL';
    case Informal = 'INFORMAL';
}
