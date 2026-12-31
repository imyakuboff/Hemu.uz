<?php

namespace App\Hemu;

// src/lib/mail.js (yuborish qismi keyin)
class Mail
{
    public static function enabled(): bool
    {
        return Cfg::get('mailProvider') === 'smtp' && (bool) (Cfg::get('smtp.host') && Cfg::get('smtp.user') && Cfg::get('smtp.pass'));
    }
}
