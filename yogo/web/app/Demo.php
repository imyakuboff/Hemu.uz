<?php
declare(strict_types=1);
/** Boshlang'ich sozlamalar (seed) va o'chirib bo'ladigan demo ma'lumot */
final class Demo {
    public static function seed(): void {
        // Namuna maqsadlar o'chiq: sonini egasi belgilab, o'zi yoqadi
        if (!Db::val('SELECT 1 FROM goals LIMIT 1')) foreach ([['Ertalabki', 'Утренняя', 'Morning', '07:00', '09:30', 3, 1, 5, 2, 0, 0], ['Kechki', 'Вечерняя', 'Evening', '17:00', '20:00', 3, 1, 5, 2, 0, 0], ['Kunlik', 'Дневная', 'Daily', '00:00', '23:59', 8, 2, 12, 3, 16, 5]] as $i => $g) Db::insert('goals', array_combine(['name_uz', 'name_ru', 'name_en', 'hm_from', 'hm_to', 'n1', 'sum1', 'n2', 'sum2', 'n3', 'sum3'], $g) + ['sort' => $i + 1]);
        if (!Db::val('SELECT 1 FROM reasons LIMIT 1')) foreach ([['client', 'Rejam o\'zgardi', 'Планы изменились', 'My plans changed'], ['client', 'Uzoq kutdim', 'Долго ждал', 'Waited too long'], ['client', 'Manzilni xato kiritdim', 'Ошибся адресом', 'Wrong address'], ['client', 'Haydovchi bekor qilishni so\'radi', 'Водитель попросил отменить', 'The driver asked me to cancel'], ['driver', 'Mijoz chiqmadi', 'Клиент не вышел', 'The client did not come'], ['driver', 'Mijoz javob bermayapti', 'Клиент не отвечает', 'The client does not answer'], ['driver', 'Mashina buzildi', 'Сломалась машина', 'The car broke down'], ['driver', 'Yuk yoki odam sig\'maydi', 'Не помещается груз или пассажиры', 'Too many people or bags'], ['staff', 'Mijoz so\'radi', 'По просьбе клиента', 'The client asked'], ['staff', 'Bo\'sh mashina yo\'q', 'Нет свободных машин', 'No free cars'], ['staff', 'Xato buyurtma', 'Ошибочный заказ', 'Wrong order']] as $i => [$w, $u, $r, $e]) Db::insert('reasons', ['who' => $w, 'name_uz' => $u, 'name_ru' => $r, 'name_en' => $e, 'sort' => $i + 1]);
        if (Db::val('SELECT 1 FROM classes LIMIT 1')) return;
        Db::tx(function () {
            $i = 0;
            foreach ([['economy', 'Ekonom', 'Эконом', 'Economy', 4, 2, 2005, 1, 6000, 1900, 300, 10000], ['comfort', 'Komfort', 'Комфорт', 'Comfort', 4, 3, 2014, 2, 8000, 2500, 400, 14000], ['business', 'Biznes', 'Бизнес', 'Business', 4, 3, 2019, 4, 18000, 4800, 800, 32000], ['minivan', 'Miniven', 'Минивэн', 'Minivan', 7, 6, 2010, 2, 14000, 3600, 500, 24000]] as [$c, $u, $r, $e, $s, $b, $y, $rk, $ba, $km, $mi, $mn]) {
                $id = Db::insert('classes', ['code' => $c, 'name_uz' => $u, 'name_ru' => $r, 'name_en' => $e, 'seats' => $s, 'bags' => $b, 'min_year' => $y, 'rank_no' => $rk, 'sort' => ++$i]);
                Db::insert('tariffs', ['class_id' => $id, 'base' => $ba, 'per_km' => $km, 'per_min' => $mi, 'min_price' => $mn]);
                if ($c !== 'minivan') foreach ([[2, 30, 25], [4, 60, 46], [8, 120, 85]] as [$h, $k, $x]) Db::insert('rentals', ['class_id' => $id, 'hours' => $h, 'km' => $k, 'price' => (int)($mn * $x / 5), 'extra_km' => $km, 'extra_min' => $mi * 2]);
            }
            // Sayt va ilovada ko'rinmaydi: eski safarlar shu klassga bog'langan, klass raqamlari ham siljimasin
            $id = Db::insert('classes', ['code' => 'courier', 'kind' => 'courier', 'name_uz' => 'Kuryer', 'name_ru' => 'Курьер', 'name_en' => 'Courier', 'seats' => 0, 'bags' => 1, 'min_year' => 1980, 'rank_no' => 1, 'sort' => 9]);
            Db::insert('tariffs', ['class_id' => $id, 'base' => 7000, 'per_km' => 1500, 'per_min' => 0, 'min_price' => 10000, 'night_pct' => 0]);
            foreach ([['plus', 'Komfort+', 'Комфорт+', 'Comfort+', 4, 3, 2018, 3, 11000, 3200, 550, 20000, 3], ['premier', 'Premyer', 'Премьер', 'Premier', 4, 3, 2021, 5, 30000, 7500, 1300, 55000, 5]] as [$c, $u, $r, $e, $s, $b, $y, $rk, $ba, $km, $mi, $mn, $so]) {
                $id = Db::insert('classes', ['code' => $c, 'name_uz' => $u, 'name_ru' => $r, 'name_en' => $e, 'seats' => $s, 'bags' => $b, 'min_year' => $y, 'rank_no' => $rk, 'sort' => $so]); Db::insert('tariffs', ['class_id' => $id, 'base' => $ba, 'per_km' => $km, 'per_min' => $mi, 'min_price' => $mn]);
            }
            foreach (['economy' => 1, 'comfort' => 2, 'business' => 4, 'minivan' => 6] as $c => $so) Db::update('classes', ['sort' => $so], 'code=?', [$c]);
            foreach ([['child', "Bolalar o'rindig'i", 'Детское кресло', 'Child seat', 5000], ['pet', 'Hayvon bilan', 'С животным', 'With a pet', 5000], ['bags', "Ko'p yuk", 'Много багажа', 'Extra luggage', 5000]] as $o) Db::insert('options', array_combine(['code', 'name_uz', 'name_ru', 'name_en', 'price'], $o));
            $ct = []; foreach ([['Toshkent', 41.3111, 69.2797], ['Samarqand', 39.6547, 66.9758], ['Buxoro', 39.7747, 64.4286], ['Andijon', 40.7821, 72.3442], ["Farg'ona", 40.3842, 71.7843], ['Namangan', 40.9983, 71.6726], ['Qarshi', 38.8606, 65.7891], ['Nukus', 42.4619, 59.6166]] as [$n, $a, $b]) {
                $ct[$n] = Db::insert('cities', ['name' => $n, 'lat' => $a, 'lng' => $b]); $p = []; for ($k = 0; $k < 16; $k++) $p[] = [round($a + .2 * sin($k * M_PI / 8), 4), round($b + .27 * cos($k * M_PI / 8), 4)];
                Db::insert('zones', ['city_id' => $ct[$n], 'name' => $n, 'kind' => 'work', 'polygon' => json_encode($p)]);
            }
            Db::insert('zones', ['city_id' => $ct['Toshkent'], 'name' => 'Toshkent aeroporti', 'kind' => 'special', 'polygon' => json_encode([[41.246, 69.262], [41.246, 69.300], [41.266, 69.300], [41.266, 69.262]])]);
            foreach ([['Samarqand', 380000, 520000], ['Buxoro', 700000, 950000], ['Andijon', 450000, 620000], ["Farg'ona", 420000, 580000], ['Namangan', 400000, 550000], ['Qarshi', 560000, 760000]] as [$n, $a, $b]) foreach ([1 => $a, 2 => $b] as $rk => $pr) Db::insert('intercity', ['from_city' => $ct['Toshkent'], 'to_city' => $ct[$n], 'class_id' => $rk, 'price' => $pr]);
            foreach ([['Toshkent xalqaro aeroporti', 'aeroport|aeroporti|аэропорт|airport', 41.2641, 69.2658], ['Toshkent Shimoliy vokzali', 'vokzal|temir yol vokzali|вокзал|train station|severniy vokzal', 41.2922, 69.2868], ['Chorsu bozori', 'chorsu|чорсу|chorsu bazaar', 41.3266, 69.2345], ['Amir Temur xiyoboni', 'amir temur|skver|сквер|амир темур', 41.3113, 69.2797], ['Mustaqillik maydoni', 'mustaqillik|площадь независимости', 41.3155, 69.2680], ['Magic City', 'medjik siti|magic city|мэджик сити', 41.3044, 69.2474], ['Tashkent City Mall', 'tashkent city|toshkent siti|ташкент сити', 41.3163, 69.2487], ['Compass Mall', 'kompas|компас|compass', 41.2392, 69.3290], ['Samarqand Darvoza', 'samarqand darvoza|самарканд дарвоза', 41.3163, 69.2310], ['Next Mall', 'next|некст', 41.2990, 69.2494], ['Chilonzor metrosi', 'chilonzor|чиланзар|chilanzar', 41.2741, 69.2044], ['Yunusobod', 'yunusobod|юнусабад|yunusabad', 41.3647, 69.2875], ['Sergeli', 'sergeli|сергели', 41.2262, 69.2196], ['Olmazor metrosi', 'olmazor|алмазар|almazar', 41.2568, 69.1958], ["Buyuk Ipak Yo'li metrosi", 'buyuk ipak yoli|максима горького|maksim gorkiy', 41.3268, 69.3286], ['Minor masjidi', 'minor|минор', 41.3367, 69.2732], ['Teleminora', 'teleminora|телебашня|tv tower', 41.3455, 69.2849], ["Qo'yliq bozori", 'qoyliq|куйлюк|kuyluk', 41.2411, 69.3357], ['Registon', 'registon|регистан|registan', 39.6547, 66.9758], ['Samarqand vokzali', 'samarqand vokzal', 39.6853, 66.9277]] as $l) Db::insert('landmarks', array_combine(['title', 'aliases', 'lat', 'lng'], $l));
            foreach ([['Kunlik', 1, 25000], ['Haftalik', 7, 150000], ['Oylik', 30, 550000]] as $p) Db::insert('sub_plans', array_combine(['name', 'days', 'price'], $p));
            Db::insert('promos', ['code' => 'YOGO1', 'kind' => 'pct', 'value' => 20, 'max_sum' => 15000, 'first_only' => 1]);
            foreach ([['yordam', 'uz', 'faq', "Ko'p so'raladigan savollar", "## Qanday buyurtma beraman?\nManzilni yozing yoki bir jumlada ayting. Narx darhol ko'rinadi.\n## Naqd to'lasam bo'ladimi?\nHa. Hisobni Payme yoki Click orqali to'ldirish ham mumkin.\n## Bekor qilish pullikmi?\nHaydovchi topilgandan keyin bir necha daqiqa bepul."], ['maxfiylik', 'uz', 'page', 'Maxfiylik siyosati', "Bu matnni xizmat egasi o'z yuristi bilan to'ldirishi kerak."], ['shartlar', 'uz', 'page', 'Foydalanish shartlari', "Bu matnni xizmat egasi o'z yuristi bilan to'ldirishi kerak."]] as $p) Db::insert('pages', array_combine(['slug', 'lang', 'kind', 'title', 'body'], $p));
        });
    }
    /** Yuk mashinasi klasslari: yo'q bo'lsagina qo'shiladi, narxini egasi panelda o'zgartiradi */
    public static function cargo(): void {
        if (Db::val("SELECT 1 FROM classes WHERE kind='cargo' LIMIT 1")) return;
        Db::tx(function () { foreach ([['van', 'Furgon, 1,5 t', 'Фургон, 1,5 т', 'Van, 1.5 t', 1, 1990, 1, 25000, 3500, 400, 50000, 20], ['truck', 'Katta yuk, 5 t', 'Грузовик, 5 т', 'Truck, 5 t', 1, 1980, 2, 50000, 6000, 700, 110000, 21]] as [$c, $u, $r, $e, $s, $y, $rk, $ba, $km, $mi, $mn, $so]) {
            $id = Db::insert('classes', ['code' => $c, 'kind' => 'cargo', 'name_uz' => $u, 'name_ru' => $r, 'name_en' => $e, 'seats' => $s, 'bags' => 0, 'min_year' => $y, 'rank_no' => $rk, 'sort' => $so]);
            Db::insert('tariffs', ['class_id' => $id, 'base' => $ba, 'per_km' => $km, 'per_min' => $mi, 'min_price' => $mn, 'free_wait' => 15]);
        } });
    }
    /** Demo: 12 haydovchi, 6 mijoz va 2 haftalik safarlar. Raqamlar +99800... — haqiqiy abonentlarga tegishli emas */
    public static function fill(): void {
        if (Db::val('SELECT 1 FROM users WHERE is_demo=1 LIMIT 1')) return;
        mt_srand(7); $dr = $cl = [];
        Db::tx(function () use (&$dr, &$cl) {
            $cars = [['Chevrolet Cobalt', 'Oq', 1], ['Chevrolet Gentra', 'Kumush', 1], ['Chevrolet Nexia 3', 'Qora', 1], ['Chevrolet Malibu', 'Qora', 2], ['Kia K5', 'Oq', 2], ['BYD Han', 'Qora', 3], ['Hyundai Staria', 'Oq', 4]];
            foreach (['Aziz', 'Bekzod', 'Sardor', 'Jasur', 'Otabek', 'Farrux', 'Ulugbek', 'Sherzod', 'Dilshod', 'Rustam', 'Anvar', 'Kamol'] as $i => $n) {
                $id = Db::insert('users', ['phone' => sprintf('+99800100%04d', $i), 'name' => $n, 'role' => 'driver', 'ref_code' => short_code(), 'is_demo' => 1, 'rating_sum' => 47 + $i % 4, 'rating_cnt' => 10]); [$c, $k, $cls] = $cars[$i % 7];
                Db::insert('drivers', ['user_id' => $id, 'kind' => 'driver', 'class_id' => $cls, 'car' => $c, 'color' => $k, 'plate' => sprintf('01A%03dDM', $i + 101), 'year' => 2021, 'status' => 'approved', 'take_delivery' => $i % 3 === 0, 'online' => $i < 9, 'online_since' => $i < 9 ? now() : null, 'lat' => 41.3111 + mt_rand(-300, 300) / 10000, 'lng' => 69.2797 + mt_rand(-400, 400) / 10000, 'heading' => mt_rand(0, 359), 'pos_at' => now()]); $dr[] = [$id, $cls];
            }
            foreach (['Nodira', 'Malika', 'Jahongir', 'Zilola', 'Akmal', 'Kamola'] as $i => $n) $cl[] = Db::insert('users', ['phone' => sprintf('+99800300%04d', $i), 'name' => $n, 'ref_code' => short_code(), 'is_demo' => 1]);
            $lm = Db::all('SELECT title,lat,lng FROM landmarks WHERE lat>41'); $tf = []; foreach (Db::all('SELECT * FROM tariffs') as $t) $tf[$t['class_id']] = $t;
            for ($i = 0; $i < 260; $i++) {
                [$a, $b] = array_values(array_intersect_key($lm, array_flip((array)array_rand($lm, 2)))); [$d, $cls] = $dr[array_rand($dr)]; $km = round(Geo::km($a['lat'], $a['lng'], $b['lat'], $b['lng']) * 1.35, 2); $m = max(3, (int)ceil($km / 26 * 60)); $t = $tf[$cls]; $p = Fare::calc($t, $km, $m)['price']; $x = mt_rand(1, 100); $st = $x < 80 ? 'done' : ($x < 93 ? 'cancelled' : 'no_car'); $at = time() - mt_rand(3600, 13 * 86400); $g = fn($s) => gmdate('Y-m-d H:i:s', $at + $s); $ok = $st === 'done';
                Db::insert('rides', ['status' => $st, 'source' => ['app', 'app', 'site', 'telegram', 'desk', 'qr'][mt_rand(0, 5)], 'client_id' => $cl[array_rand($cl)], 'driver_id' => $ok ? $d : null, 'class_id' => $cls, 'tariff_id' => $t['id'], 'from_title' => $a['title'], 'from_lat' => $a['lat'], 'from_lng' => $a['lng'], 'to_title' => $b['title'], 'to_lat' => $b['lat'], 'to_lng' => $b['lng'], 'stops' => '[]', 'options' => '[]', 'km' => $km, 'minutes' => $m, 'price' => $p, 'lines_json' => '[]', 'commission' => $ok ? (int)round($p * .12) : 0, 'share_token' => token(24), 'created_at' => $g(0), 'search_at' => $g(0), 'accepted_at' => $ok ? $g(40) : null, 'arrived_at' => $ok ? $g(40 + mt_rand(200, 700)) : null, 'started_at' => $ok ? $g(900) : null, 'done_at' => $ok ? $g(900 + 60 * $m) : null, 'cancelled_at' => $st === 'cancelled' ? $g(120) : null, 'cancel_by' => $st === 'cancelled' ? 'client' : null, 'is_demo' => 1]);
            }
            Db::insert('points', ['code' => short_code(), 'name' => 'Demo mehmonxona', 'address' => 'Amir Temur xiyoboni', 'spot' => 'Bosh kirish', 'lat' => 41.3113, 'lng' => 69.2797]);
        });
    }
    /** Bitta haydovchiga sinov buyurtmasi va atrofida povisheniya zonalari: 3 soat turadi, komissiyasiz. Qayta yuborilsa, eskisi yopiladi */
    public static function order(int $driver): int {
        return Db::tx(function () use ($driver) {
            $d = Db::one("SELECT * FROM drivers WHERE user_id=? AND kind='driver' FOR UPDATE", [$driver]) ?? fail('not_driver'); if ($d['status'] !== 'approved') fail('not_approved'); if ($d['lat'] === null) fail('no_position');
            if (Db::val("SELECT 1 FROM rides WHERE driver_id=? AND status IN ('accepted','arrived','started') LIMIT 1", [$driver])) fail('driver_busy', 409);
            foreach (Db::all("SELECT id FROM rides WHERE is_demo=1 AND status='searching'") as $r) { Db::update('offers', ['status' => 'expired'], "ride_id=? AND status='sent'", [$r['id']]); Db::update('rides', ['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_by' => 'system'], 'id=?', [$r['id']]); }
            $c = (int)(Db::val('SELECT id FROM users WHERE phone=?', ['+998009990001']) ?: Db::insert('users', ['phone' => '+998009990001', 'name' => 'Demo mijoz', 'ref_code' => short_code(), 'is_demo' => 1]));
            $la = (float)$d['lat']; $lo = (float)$d['lng']; $end = now(3 * 3600); $base = ['client_id' => $c, 'status' => 'searching', 'stops' => '[]', 'options' => '[]', 'is_demo' => 1, 'search_at' => $end];
            // Talab nuqtalari eng yuqori klassda va boshqa haydovchiga taklif bo'lib ketmaydi: har biriga yopiq taklif yoziladi
            $top = (int)Db::val("SELECT id FROM classes WHERE kind='taxi' ORDER BY rank_no DESC LIMIT 1"); $all = array_column(Db::all("SELECT user_id FROM drivers WHERE kind='driver' AND status='approved'"), 'user_id');
            foreach ([[29, -3], [18, 3], [34, -17], [38, 1], [14, -15], [26, 13], [42, -11], [10, 7], [64, 66], [70, 73], [60, 79], [74, 61], [67, 86], [-36, 51], [-42, 61], [-31, 63], [-46, 49], [54, -99], [60, -107], [48, -109], [64, -95]] as [$y, $x]) {
                $id = Db::insert('rides', $base + ['class_id' => $top, 'from_title' => 'Demo talab', 'from_lat' => $la + $y / 1000, 'from_lng' => $lo + $x / 1000, 'km' => 5, 'minutes' => 10, 'price' => 30000, 'lines_json' => '[]', 'share_token' => token(24), 'comment' => 'DEMO']);
                foreach ($all as $u) Db::insert('offers', ['ride_id' => $id, 'driver_id' => $u, 'status' => 'expired', 'km' => 0, 'expires_at' => now()]);
            }
            $a = ['title' => 'Demo mijoz joyi', 'lat' => $la + .0180, 'lng' => $lo - .0090]; $b = ['title' => 'Demo manzil', 'lat' => $la - .0400, 'lng' => $lo + .1000];
            $r = Geo::route([$a, $b]); $p = Fare::calc(Fare::tariff((int)$d['class_id'], []), (float)$r['km'], (int)$r['min'], Fare::surge($a));
            $id = Db::insert('rides', $base + ['class_id' => $d['class_id'], 'from_title' => $a['title'], 'from_lat' => $a['lat'], 'from_lng' => $a['lng'], 'to_title' => $b['title'], 'to_lat' => $b['lat'], 'to_lng' => $b['lng'], 'km' => $r['km'], 'minutes' => $r['min'], 'surge' => $p['surge'], 'price' => $p['price'], 'lines_json' => json_encode($p['lines']), 'share_token' => token(24), 'comment' => 'DEMO buyurtma — sinov uchun']);
            $km = round(Geo::km($la, $lo, $a['lat'], $a['lng']), 2); Db::insert('offers', ['ride_id' => $id, 'driver_id' => $driver, 'km' => $km, 'expires_at' => $end]); foreach ($all as $u) if ((int)$u !== $driver) Db::insert('offers', ['ride_id' => $id, 'driver_id' => $u, 'status' => 'expired', 'km' => 0, 'expires_at' => now()]); Rides::event($id, 'created', null, 'demo');
            Notify::push("user:$driver", 'offer', ['ride_id' => $id, 'km' => $km, 'left' => 120]); Notify::user($driver, 'Demo buyurtma keldi', 'Ilovani ochib, buyurtmani surib qabul qiling', $id);
            return $id;
        });
    }
    /** Faqat is_demo=1 yozuvlarini o'chiradi; haqiqiy ma'lumotga tegmaydi */
    public static function wipe(): void {
        Db::tx(function () {
            $u = 'SELECT id FROM users WHERE is_demo=1'; $r = "SELECT id FROM rides WHERE is_demo=1 OR client_id IN ($u) OR driver_id IN ($u)";
            foreach (['ride_events', 'offers', 'ratings', 'sos'] as $t) Db::run("DELETE FROM $t WHERE ride_id IN ($r)");
            Db::run("DELETE FROM ledger WHERE owner='user' AND owner_id IN ($u)"); Db::run("DELETE FROM balances WHERE owner='user' AND owner_id IN ($u)");
            Db::run("DELETE FROM rides WHERE is_demo=1 OR client_id IN ($u) OR driver_id IN ($u)");
            foreach (['sessions', 'places', 'notices', 'close_people', 'regulars', 'passes', 'bot_chats', 'messages', 'tickets'] as $t) Db::run("DELETE FROM $t WHERE user_id IN ($u)");
            foreach (['drivers' => 'user_id', 'documents' => 'driver_id', 'returns_' => 'driver_id', 'trips' => 'driver_id', 'bookings' => 'client_id'] as $t => $c) Db::run("DELETE FROM $t WHERE $c IN ($u)");
            Db::run("DELETE FROM points WHERE name='Demo mehmonxona'"); Db::run('DELETE FROM users WHERE is_demo=1');
        });
    }
}
