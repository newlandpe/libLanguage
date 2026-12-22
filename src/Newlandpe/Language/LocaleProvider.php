<?php

declare(strict_types=1);

namespace Newlandpe\Language;

interface LocaleProvider {

    public function getLocaleResolver(): LocaleResolverInterface;
}
