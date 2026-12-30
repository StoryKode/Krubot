<?php

namespace KrubiK\Attributes;
/*
| Krubot BotEngine: The Architect's Lexicon [×vRC.8×] 🚀📜
|--------------------------------------------------------------------------
| This is **a Playground For Mastery**, a laboratory of ***Software Dev Artistry***;
| not a weapon for production's final battles.
|
| Our Bond: ***"Rebuilding The Rebellion"*** Within S.N.P. (The Foundation of Pure Power & Revel).
| Your Mandate [MIT]: Deconstruct Krubot. Command it. Master it. You are The Architect Now!
|
| *Go build something revolutionary!* 💜⚡️
*/

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class OnText
{
    public function __construct(
        public string $pattern
    ) {}

    /*
        public string $pattern;

        public function __construct(string $pattern)
        {
            // هیچ تغییری ایجاد نمی‌کنیم.
            // اجازه می‌دهیم Regex ('/^\d+$/') یا متن ساده ('سلام') باشد.
            $this->pattern = $pattern;
        }
    */
}
