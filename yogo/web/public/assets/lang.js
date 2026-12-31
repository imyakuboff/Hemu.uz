// O'zbekcha matn — kalit. Tarjima: [ruscha, inglizcha]
import { S } from './core.js';
const D = `
Yetib keladi|Приедет|Arrives at
Qayerga boramiz?|Куда едем?|Where to?
Narx safardan oldin ma’lum|Цена известна до поездки|Price known before the ride
dan|и выше|and up
Manzilni yozing yoki xaritani bosing|Введите адрес или нажмите на карту|Type an address or tap the mapTaksi|Такси|Taxi
Yetkazish|Доставка|Delivery
Shaharlararo|Межгород|Intercity
Ijara|Аренда|Rental
Buyurtma|Заказ|Order
Safarlar|Поездки|Trips
Hamyon|Кошелёк|Wallet
Yordam|Помощь|Help
Profil|Профиль|Profile
Haydovchilarga|Водителям|Drivers
Biznesga|Бизнесу|Business
Kirish|Войти|Sign in
Qayerdan|Откуда|From
Qayerga|Куда|To
To‘xtash joyi|Остановка|Stop
Bir jumlada yozing: ertaga 8 da Chorsudan aeroportga|Одной фразой: завтра в 8 от Чорсу до аэропорта|In one phrase: from Chorsu to airport tomorrow at 8 am
Hozir|Сейчас|Now
Vaqtni tanlash|Выбрать время|Pick a time
Naqd|Наличные|Cash
Kompaniya|Компания|Company
Buyurtma berish|Заказать|Order
Qo‘shimcha|Дополнительно|Extras
Izoh|Комментарий|Comment
Promokod|Промокод|Promo code
Kim yuradi|Кто поедет|Who rides
O‘zim|Я сам|Me
Boshqa odam|Другой человек|Someone else
Ismi|Имя|Name
Telefoni|Телефон|Phone
Qaytim kerak|Нужна сдача с|Change from
Bonus bilan to‘lash|Оплатить бонусами|Pay with bonuses
Qabul qiluvchi|Получатель|Recipient
Eshik oldiga qoldirish|Оставить у двери|Leave at the door
Kichik|Маленькая|Small
O‘rta|Средняя|Medium
Katta|Большая|Large
Telefon raqamingiz|Ваш номер телефона|Your phone number
Kod olish|Получить код|Get code
SMS dagi kod|Код из SMS|SMS code
Tasdiqlash|Подтвердить|Confirm
Taklif kodi|Код приглашения|Invite code
Mashina qidiryapmiz|Ищем машину|Finding a car
Bekor qilish|Отменить|Cancel
Narxni oshirish|Поднять цену|Raise the price
Safar kodi|Код поездки|Ride code
Qabul qiluvchi kodi|Код получателя|Recipient code
Ulashish|Поделиться|Share
Yozish|Написать|Message
Qo‘ng‘iroq|Позвонить|Call
Bekor qilishni tasdiqlaysizmi?|Точно отменить?|Cancel this order?
Yordam chaqirilsinmi? Xodimlarimiz va joylashuvingiz ko‘radi.|Вызвать помощь? Сотрудники увидят, где вы.|Call for help? Our staff will see your location.
Safar qanday o‘tdi?|Как прошла поездка?|How was your trip?
Yuborish|Отправить|Send
Choychaqa|Чаевые|Tip
Qayta buyurtma|Повторить|Order again
Rejalashtirilgan|Запланирован|Scheduled
Qidirilmoqda|Поиск|Searching
Yo‘lda|Едет к вам|On the way
Yetib keldi|На месте|Arrived
Safarda|В пути|In progress
Yakunlandi|Завершён|Completed
Bekor qilingan|Отменён|Cancelled
Mashina topilmadi|Машина не найдена|No car found
Chaqirish|Подача|Base fare
Masofa|Расстояние|Distance
Vaqt|Время|Time
To‘xtashlar|Остановки|Stops
Minimal narxgacha|До минимальной цены|Up to minimum fare
Tungi vaqt|Ночное время|Night rate
Yuqori talab|Высокий спрос|High demand
Yaxlitlash|Округление|Rounding
Qat’iy narx|Фиксированная цена|Fixed price
Chegirma|Скидка|Discount
Jami|Итого|Total
Hisob|Счёт|Balance
Bonus|Бонусы|Bonuses
To‘ldirish|Пополнить|Top up
To‘lov tizimi hali ulanmagan|Платёжная система ещё не подключена|Online payment is not connected yet
Harakatlar|История|History
Hali yo‘q|Пока пусто|Nothing yet
Manzillarim|Мои адреса|My places
Uy|Дом|Home
Ish|Работа|Work
Yaqinlarim|Близкие|Close people
Jadval bo‘yicha safarlar|Поездки по расписанию|Regular trips
Doimiy narx|Постоянная цена|Fixed-price pass
Do‘stni taklif qiling|Пригласите друга|Invite a friend
Sizning kodingiz|Ваш код|Your code
Oddiy rejim|Простой режим|Simple mode
Yirik tugma va harflar|Крупные кнопки и буквы|Large buttons and text
Chiqish|Выйти|Sign out
Hisobni o‘chirish|Удалить аккаунт|Delete account
Saqlash|Сохранить|Save
Qo‘shish|Добавить|Add
O‘chirish|Удалить|Remove
Bildirishnomalar|Уведомления|Notifications
Qaytish reyslari|Обратные рейсы|Return trips
Shahriga qaytayotgan haydovchilar arzonroq olib ketadi|Водители, едущие домой, возьмут дешевле|Drivers heading home take you for less
Joy band qilish|Забронировать|Book
Savolingiz|Ваш вопрос|Your question
Murojaatlarim|Мои обращения|My requests
Yangi murojaat|Новое обращение|New request
Xabar|Сообщение|Message
Shaharda tez va aniq narxda|По городу быстро и по точной цене|Around the city, fast and at a clear price
Narx buyurtmadan oldin ma’lum. Ro‘yxatdan o‘tish — bitta SMS.|Цена известна до заказа. Регистрация — одно SMS.|You see the price first. Sign up with one SMS.
Yo‘l bo‘ylab taxminiy masofa|Расстояние приблизительное|Approximate distance
Manzilni kiriting, narxni ko‘rsatamiz|Введите адрес, покажем цену|Enter an address to see the price
Paketni tanlang|Выберите пакет|Choose a package
soat|ч|h
km|км|km
daqiqa|мин|min
kishi|чел.|seats
Xaritadan tanlash|Выбрать на карте|Pick on the map
Mening joyim|Моё место|My location
Haydovchi bo‘ling|Станьте водителем|Become a driver
Mashina, velosiped yoki piyoda. O‘zingizga qulay vaqtda ishlang.|На машине, велосипеде или пешком. В удобное время.|By car, bike or on foot. Work when it suits you.
Boshlash|Начать|Start
Kompaniyalar uchun|Компаниям|For companies
Xodimlar yuradi, hisob bitta. Limitlar va API bor.|Сотрудники ездят, счёт один. Есть лимиты и API.|Your team rides, one bill. Limits and an API.
Posilka shahar bo‘ylab|Посылка по городу|Parcels across the city
Qabul qiluvchi kodi bilan xavfsiz topshiriladi.|Вручаем только по коду получателя.|Handed over only with the recipient’s code.
Shaharlararo qat’iy narx|Межгород по твёрдой цене|Intercity at a fixed price
Savdolashishsiz, narxi oldindan ma’lum.|Без торга, цена известна заранее.|No haggling, price known in advance.
Toza emas|Грязно|Not clean
Kechikdi|Опоздал|Late
Qo‘pol|Грубость|Rude
Haydash|Вождение|Driving
Yo‘l|Маршрут|Route
Tirbandlik|Пробки|Traffic
Narx|Цена|Price
Ilova|Приложение|App
Ob-havo|Погода|Weather
Telegram yoki SMS orqali ham buyurtma berish mumkin|Можно заказать и через Telegram или SMS|You can also order by Telegram or SMS
Salom, chiqyapman|Здравствуйте, выхожу|Hello, coming out
2 daqiqa kuting|Подождите 2 минуты|Please wait 2 minutes
Kirish oldidaman|Я у входа|I am at the entrance
Yetib keldim|Я на месте|I have arrived
Tirbandlikdaman|Стою в пробке|Stuck in traffic
Mashinani kuzatish|Следить за машиной|Track the car
Yopish|Закрыть|Close
Maxfiylik|Конфиденциальность|Privacy
Shartlar|Условия|Terms`;
const M = Object.fromEntries(D.split('\n').map(l => { const [k, ...v] = l.split('|'); return [k, v]; }));
export const t = s => S.lang === 'uz' ? s : M[s]?.[S.lang === 'ru' ? 0 : 1] ?? s;
