<?php

declare(strict_types=1);

/*
 * This file is part of SolidInvoice project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace SolidInvoice\CoreBundle\Pdf;

use Mpdf\Language\LanguageToFont as MpdfLanguageToFont;
use Override;

/**
 * mPDF's own choice of font per language, except for Bengali.
 */
final class LanguageToFont extends MpdfLanguageToFont
{
    public const string BENGALI = 'freeserifbengali';

    /**
     * @param string $llcc
     * @param bool   $adobeCJK
     *
     * @return array{bool, string}
     */
    #[Override]
    public function getLanguageOptions($llcc, $adobeCJK): array
    {
        return $llcc === 'bn' ? [false, self::BENGALI] : parent::getLanguageOptions($llcc, $adobeCJK);
    }
}
