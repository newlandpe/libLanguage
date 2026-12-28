<?php

declare(strict_types=1);

namespace Newlandpe\Language;

use pocketmine\player\Player;

class DefaultLocaleResolver implements LocaleResolverInterface {

    public function resolve(Player $player): string {
        $languageManager = $player->getServer()->getPluginManager()->getPlugin("LanguageManager");
        if ($languageManager !== null && $languageManager->isEnabled()) {
            $resolve = [$languageManager, 'getPlayerLocale'];
            if (is_callable($resolve)) {
                /** @var callable(Player): mixed $resolve */
                $locale = $resolve($player);
                if (is_string($locale) && $locale !== '') {
                    return $locale;
                }
            }
        }

        return $player->getLocale();
    }
}