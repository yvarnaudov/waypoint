<?php

namespace App\Services;

/** Friendly random nicknames for guests: an animal and a number, so no real names end up on a leaderboard. */
class GuestNames
{
    private const ANIMALS = [
        'en' => ['Fox', 'Owl', 'Bear', 'Wolf', 'Hare', 'Deer', 'Hedgehog', 'Squirrel', 'Eagle', 'Falcon', 'Otter', 'Badger', 'Lynx', 'Heron', 'Turtle', 'Frog'],
        'bg' => ['Лисица', 'Бухал', 'Мечка', 'Вълк', 'Заек', 'Елен', 'Таралеж', 'Катерица', 'Орел', 'Сокол', 'Видра', 'Язовец', 'Рис', 'Чапла', 'Костенурка', 'Жаба'],
    ];

    public function random(?string $locale = null): string
    {
        $animals = self::ANIMALS[$locale ?? app()->getLocale()] ?? self::ANIMALS['en'];

        return $animals[array_rand($animals)].' '.random_int(10, 99);
    }
}
