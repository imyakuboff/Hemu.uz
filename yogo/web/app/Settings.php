<?php
declare(strict_types=1);
/** Sozlamalar va funksiya kalitlari. Yangi funksiya qo'shilsa — faqat FEATURES ga bitta qator. */
final class Settings {
    // kalit => [guruh, nomi, izohi, boshlang'ich holati]
    public const FEATURES = [
        'phrase' => ['Buyurtmalar', 'Bir jumlada buyurtma', '«Ertaga 8 da uydan aeroportga», matn yoki ovoz bilan', 1],
        'scheduled' => ['Buyurtmalar', 'Oldindan buyurtma', 'Mashina kerakli kun va soatga', 1],
        'regular' => ['Buyurtmalar', 'Jadval bo\'yicha', 'Tanlangan kunlarda buyurtma o\'zi yaratiladi', 1],
        'pass' => ['Buyurtmalar', 'Doimiy narx', 'Badal evaziga bitta yo\'nalish 30 kun bir xil narxda', 0],
        'returns' => ['Buyurtmalar', 'Qaytish reysi arzon', 'Boshqa shahardan qaytayotgan haydovchi chegirma bilan oladi', 1],
        'board' => ['Buyurtmalar', 'Oldindan buyurtmalar doskasi', 'Haydovchi keyingi buyurtmalarni o\'zi tanlaydi', 1],
        'surge' => ['Buyurtmalar', 'Talab oshganda narx', 'Mashina yetmaganda narx ko\'tariladi', 1],
        'raise' => ['Buyurtmalar', 'Narxni oshirish', 'Mijoz qidiruv paytida narxni o\'zi oshiradi', 1],
        'change' => ['Buyurtmalar', 'Qaytim', 'Mijoz qaysi kupyuradan qaytim kerakligini aytadi', 1],
        'promise' => ['Buyurtmalar', 'Vaqt va\'dasi', 'Mashina kechiksa mijozga bonus', 0],
        'delivery' => ['Yetkazish va xizmatlar', 'Yetkazib berish', 'Posilkani taksi haydovchilari olib boradi', 1],
        'receiver_code' => ['Yetkazish va xizmatlar', 'Qabul qiluvchi kodi', 'Posilka faqat kod bilan beriladi', 1],
        'delivery_photo' => ['Yetkazish va xizmatlar', 'Topshirish surati', 'Haydovchi albatta surat oladi', 0],
        'leave_door' => ['Yetkazish va xizmatlar', 'Eshik oldiga qoldirish', 'Kod o\'rniga surat', 1],
        'cargo' => ['Yetkazish va xizmatlar', 'Yuk tashish', 'Furgon va yuk mashinasi buyurtma qilinadi', 1],
        'rental' => ['Yetkazish va xizmatlar', 'Haydovchi bilan ijara', 'Soat va kilometr paketlari', 1],
        'intercity' => ['Yetkazish va xizmatlar', 'Shaharlararo', 'Narxi oldindan ma\'lum yo\'nalishlar', 1],
        'trips' => ['Yetkazish va xizmatlar', 'Shaharlararo reyslar', 'Haydovchi reys ochadi, yo\'lovchi o\'rindiq yoki posilka uchun joy oladi', 1],
        'telegram' => ['Ilovasiz buyurtma', 'Telegram', 'Buyurtma bot ichida', 1],
        'whatsapp' => ['Ilovasiz buyurtma', 'WhatsApp', 'Meta Cloud API biznes raqami kerak', 0],
        'sms' => ['Ilovasiz buyurtma', 'SMS', 'Internetsiz odamlar uchun, faqat naqd', 0],
        'points' => ['Ilovasiz buyurtma', 'QR-kodli nuqtalar', 'Mehmonxona mehmoni kamerani tutadi, manzil tayyor', 1],
        'widget' => ['Ilovasiz buyurtma', 'Boshqa saytlar uchun tugma', 'Bitta qator kod bilan buyurtma oynasi', 1],
        'chat' => ['Muloqot va xavfsizlik', 'Mijoz va haydovchi chati', 'Tayyor iboralar bilan', 1],
        'desk_chat' => ['Muloqot va xavfsizlik', 'Dispetcher chati', 'Haydovchi bilan yozishma', 1],
        'share' => ['Muloqot va xavfsizlik', 'Safarni ulashish', 'Yaqinlar mashinani havola orqali ko\'radi', 1],
        'sos' => ['Muloqot va xavfsizlik', 'SOS tugmasi', 'Xodimlarga signal va joylashuv', 1],
        'pin' => ['Muloqot va xavfsizlik', 'Safar kodi', 'Haydovchi yo\'lovchi kodisiz boshlay olmaydi', 0],
        'fake_gps' => ['Muloqot va xavfsizlik', 'Soxta GPS himoyasi', 'Joyni soxtalashtirgan haydovchiga buyurtma yo\'q', 1],
        'radar' => ['Muloqot va xavfsizlik', 'Tezlik radari ogohlantirishi', 'Haydovchi radarga yaqinlashganda ilova ovoz bilan aytadi', 1],
        'hours_limit' => ['Muloqot va xavfsizlik', 'Liniya soat limiti', 'Charchagan haydovchi dam oladi', 1],
        'promos' => ['Targ\'ibot', 'Promokodlar', 'Kod bo\'yicha va avtomatik chegirmalar', 1],
        'goals' => ['Targ\'ibot', 'Maqsadlar va Yogo Go', 'Haydovchi safar, obuna va ulashish uchun Go yig\'adi, komissiyasiz kunga almashtiradi', 1],
        'cashback' => ['Targ\'ibot', 'Safar uchun bonus', 'Narxning bir qismi bonus bo\'lib qaytadi', 0],
        'referral' => ['Targ\'ibot', 'Do\'stni taklif qil', 'Birinchi safardan keyin ikkalasiga sovg\'a', 1],
        'companies' => ['Kompaniya va avtoparklar', 'Kompaniyalar', 'Xodim yuradi, kompaniya to\'laydi', 1],
        'company_apply' => ['Kompaniya va avtoparklar', 'Kompaniya arizalari', 'Saytda ro\'yxatdan o\'tadi, siz tasdiqlaysiz', 1],
        'company_api' => ['Kompaniya va avtoparklar', 'Kompaniyalar uchun API', 'O\'z dasturidan mashina chaqiradi', 1],
        'fleets' => ['Kompaniya va avtoparklar', 'Avtoparklar', 'Egasi haydovchi va pulini o\'zi boshqaradi', 1],
        'fleet_apply' => ['Kompaniya va avtoparklar', 'Avtopark arizalari', 'Saytdan ariza, siz tasdiqlaysiz', 1],
        'driver_subs' => ['Kompaniya va avtoparklar', 'Haydovchi obunasi', 'Komissiya o\'rniga kunlik yoki oylik to\'lov', 1],
        'ai' => ['Egasiga yordam', 'AI yordamchi', 'Qo\'llab-quvvatlash uchun javob qoralamasi, API kalit kerak', 0],
        'tips' => ['Egasiga yordam', 'Egasiga maslahatlar', 'Pul qayerda yo\'qolayotganini ko\'rsatadi', 1],
        'activity' => ['Haydovchi intizomi', 'Faollik bali', 'Qabul qilgani uchun ball qo\'shiladi, rad etsa ayriladi. Bali past haydovchiga buyurtma kelmaydi', 0],
        'next_order' => ['Haydovchi intizomi', 'Keyingi buyurtma (2-liniya)', 'Bo\'sh mashina bo\'lmasa, safarni yaqinda tugatayotgan haydovchiga taklif qilinadi', 1],
        'topup_ask' => ['Haydovchi intizomi', 'Naqd va karta orqali to\'ldirish', 'Haydovchi so\'rov yuboradi, xodim pulni olgach tasdiqlaydi', 1],
        'radio' => ['Muloqot va xavfsizlik', 'Ratsiya', 'Dispetcher va haydovchilar tugmani bosib turib ovozli gaplashadi', 1],
        'simple_mode' => ['Ilova va sayt', 'Oddiy rejim', 'Keksalar uchun yirik tugmalar', 1],
        'dark_toggle' => ['Ilova va sayt', 'Tungi rejim tugmasi', 'Sayt va kabinetda oy belgisi', 1],
    ];
    // kalit => [boshlang'ich, maxfiymi]
    public const DEFAULTS = [
        'brand_name' => ['Yogo', 0], 'brand_color' => ['#406fe5', 0], 'support_phone' => ['', 0], 'emergency' => ['112', 0], 'tz_offset' => ['5', 0],
        'search_radius_km' => ['6', 0], 'offer_seconds' => ['15', 0], 'search_minutes' => ['6', 0], 'offer_mode' => ['nearest', 0],
        'hours_max' => ['12', 0], 'debt_limit' => ['100000', 0], 'surge_max' => ['2.0', 0], 'free_cancel_min' => ['3', 0],
        'cashback_pct' => ['5', 0], 'bonus_pay_pct' => ['30', 0], 'ref_bonus' => ['10000', 0], 'promise_late_min' => ['5', 0], 'promise_bonus' => ['5000', 0], 'pass_fee_pct' => ['30', 0],
        'go_day_price' => ['50', 0], 'go_share' => ['1', 0], 'go_sub' => ['1', 0], 'go_tg' => ['', 0], 'go_ig' => ['', 0],
        'points_start' => ['100', 0], 'points_max' => ['150', 0], 'points_min' => ['50', 0], 'points_accept' => ['1', 0], 'points_decline' => ['-2', 0], 'points_timeout' => ['-3', 0], 'points_cancel' => ['-5', 0], 'points_daily' => ['10', 0],
        'offer_radii' => ['', 0], 'next_km' => ['2', 0], 'ad_first' => ['1', 0], 'ad_discount' => ['0', 0], 'short_m' => ['0', 0], 'short_fine' => ['0', 0], 'short_block' => ['0', 0],
        'trip_pct' => ['10', 0], 'trip_fee' => ['0', 0], 'trip_door_km' => ['30', 0], 'payout_day' => ['0', 0], 'topup_cash' => ['', 0], 'topup_card' => ['', 0], 'radio_secs' => ['30', 0], 'radio_days' => ['7', 0], 'radio_talk' => ['1', 0],
        'tiles_url' => ['https://tile.openstreetmap.org/{z}/{x}/{y}.png', 0], 'geocoder_url' => ['https://photon.komoot.io', 0], 'router_url' => ['https://router.project-osrm.org', 0],
        'sms_provider' => ['log', 0], 'eskiz_token' => ['', 1], 'sms_from' => ['4546', 0], 'sms_in_secret' => ['', 1], 'test_phones' => ['', 0],
        'tg_token' => ['', 1], 'tg_secret' => ['', 1], 'wa_phone_id' => ['', 0], 'wa_token' => ['', 1], 'wa_app_secret' => ['', 1], 'wa_verify' => ['', 1],
        'payme_id' => ['', 0], 'payme_key' => ['', 1], 'click_service' => ['', 0], 'click_merchant' => ['', 0], 'click_key' => ['', 1],
        'ai_url' => ['', 0], 'ai_key' => ['', 1], 'ai_model' => ['', 0], 'radar_at' => ['0', 0], // radarlar keyingi yangilanadigan vaqt
    ];
    private static ?array $c = null;
    private static function load(): array {
        if (self::$c === null) { self::$c = []; foreach (Db::all('SELECT * FROM settings') as $r) self::$c[$r['k']] = $r['secret'] ? self::open($r['v']) : $r['v']; }
        return self::$c;
    }
    public static function get(string $k): string { return self::load()[$k] ?? (string)self::DEFAULTS[$k][0]; }
    public static function num(string $k): float { return (float)self::get($k); }
    public static function on(string $f): bool { return (bool)(int)(self::load()["f.$f"] ?? self::FEATURES[$f][3]); }
    public static function need(string $f): void { if (!self::on($f)) fail('feature_off', 403); }
    public static function set(string $k, string $v): void {
        $secret = 0;
        if (str_starts_with($k, 'f.')) { if (!isset(self::FEATURES[substr($k, 2)])) fail('bad_field', 422, ['field' => $k]); $v = $v ? '1' : '0'; }
        else { if (!isset(self::DEFAULTS[$k])) fail('bad_field', 422, ['field' => $k]); $secret = self::DEFAULTS[$k][1]; }
        Db::run('REPLACE INTO settings (k, v, secret) VALUES (?,?,?)', [$k, $secret ? self::seal($v) : $v, $secret]);
        self::$c = null;
    }
    // Maxfiy qiymatlar bazada shifrlangan (APP_KEY bilan, libsodium)
    private static function key(): string { if (strlen(env('APP_KEY')) < 32) throw new RuntimeException('APP_KEY yo\'q'); return hash('sha256', env('APP_KEY'), true); }
    private static function seal(string $v): string { $n = random_bytes(24); return base64_encode($n . sodium_crypto_secretbox($v, $n, self::key())); }
    private static function open(string $v): string { $b = base64_decode($v); return (string)sodium_crypto_secretbox_open(substr($b, 24), substr($b, 0, 24), self::key()); }
    /** Bekor qilishda tanlanadigan tayyor sabablar: kim uchunligi bo'yicha */
    private static function reasons(): array { $o = ['client' => [], 'driver' => [], 'staff' => []]; foreach (Db::all('SELECT who,name_uz,name_ru,name_en FROM reasons WHERE active=1 ORDER BY sort,id') as $r) $o[$r['who']][] = ['uz' => $r['name_uz'], 'ru' => $r['name_ru'] ?: $r['name_uz'], 'en' => $r['name_en'] ?: $r['name_uz']]; return $o; }
    /** Ilova va sayt uchun ochiq sozlamalar */
    public static function publicConfig(): array {
        $f = []; foreach (self::FEATURES as $k => $_) $f[$k] = self::on($k); $f['trips'] = Trips::ready(); // yo'nalish kiritilmaguncha bo'lim ko'rinmaydi
        return ['name' => self::get('brand_name'), 'color' => self::get('brand_color'), 'phone' => self::get('support_phone'), 'login' => Auth::byMail() ? 'email' : 'phone', 'emergency' => self::get('emergency'), 'tiles' => self::get('tiles_url'),
            'tz' => (int)self::get('tz_offset'), 'rt' => env('RT_PUBLIC'), 'features' => $f, 'pay' => array_values(array_filter(['payme' => self::get('payme_id') ? 'payme' : null, 'click' => self::get('click_service') ? 'click' : null])),
            'reasons' => self::reasons(), 'radio_secs' => (int)self::get('radio_secs'),
            'cities' => Db::all('SELECT id,name,lat,lng FROM cities WHERE active=1')];
    }
}
