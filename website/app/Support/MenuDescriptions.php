<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A short description for every dish (Modern Standard Arabic and English), keyed by the English name.
 * The owner can change any of them later from Admin > Menu; filling them in never overwrites their text.
 */
final class MenuDescriptions
{
    /** The single line every banquet had before; replaced by the dish's own description. */
    public const OLD_BANQUET = 'تأتي الذبيحة مع العيش، اختر نوع الذبيحة';
    public const OLD_BANQUET_EN = 'Whole lamb served on rice. Choose the type of lamb';

    private const BANQUET_AR = ' تُقدَّم الذبيحة كاملة على صينية الأرز، ويمكنك اختيار نوعها وعدد الصحون.';
    private const BANQUET_EN = ' Served whole on a tray of rice; choose the kind of lamb and the number of plates.';
    private const COOK_AR = ' أحضر ذبيحتك ونطبخها لك في مطبخنا، مع الأرز والتوابل.';
    private const COOK_EN = ' Bring your own lamb and we cook it in our kitchen, with rice and spices.';

    public const ALL = [
        // banquets
        'Mandi' => ['ذبيحة مطهوة على طريقة المندي في التنور ببطء حتى تنضج وتطرى، بنكهة الدخان الخفيفة.'.self::BANQUET_AR, 'A whole lamb slow-cooked mandi style in the tannour until tender, with a light smoky taste.'.self::BANQUET_EN],
        'Madhbi' => ['ذبيحة مشوية على الحجر الساخن على طريقة المظبي، بقشرة ذهبية ولحم طري.'.self::BANQUET_AR, 'A whole lamb grilled madhbi style on hot stones, golden outside and tender inside.'.self::BANQUET_EN],
        'Maghli' => ['ذبيحة مسلوقة بالتوابل ثم محمّرة، بلحم طري ومرق غني.'.self::BANQUET_AR, 'A whole lamb boiled with spices and then browned, tender with a rich broth.'.self::BANQUET_EN],
        'Zirbyan' => ['ذبيحة مطهوة مع أرز الزربيان المتبّل بالزعفران والبهارات.'.self::BANQUET_AR, 'A whole lamb cooked with zurbian rice spiced with saffron.'.self::BANQUET_EN],
        'Ghouzi' => ['ذبيحة غوزي محمّرة في الفرن على الطريقة الخليجية.'.self::BANQUET_AR, 'A whole ghouzi lamb roasted in the oven, Gulf style.'.self::BANQUET_EN],
        'Mahshi' => ['ذبيحة محشوة بالأرز والمكسرات والتوابل، ومطهوة حتى تنضج تمامًا.'.self::BANQUET_AR, 'A whole lamb stuffed with rice, nuts and spices, cooked until done.'.self::BANQUET_EN],
        'Mufattah' => ['ذبيحة مفطّحة مطهوة بالتوابل على الطريقة السعودية.'.self::BANQUET_AR, 'A whole mufattah lamb cooked with spices, Saudi style.'.self::BANQUET_EN],
        'Cooking service of Hump' => ['خدمة طبخ القاعود (الحاشي الصغير) دون أرز، تُحجز قبل الموعد بثلاث ساعات على الأقل.', 'We cook your young camel (qaud) without rice; book at least three hours ahead.'],
        // cooking service
        'Lamb Cooking As Mandi' => ['طبخ ذبيحتك على طريقة المندي في التنور.'.self::COOK_AR, 'Your lamb cooked mandi style in the tannour.'.self::COOK_EN],
        'Lamb Cooking As Boiled' => ['طبخ ذبيحتك مسلوقة بالتوابل ثم محمّرة.'.self::COOK_AR, 'Your lamb boiled with spices and then browned.'.self::COOK_EN],
        'Lamb Cooking As Zirbyan' => ['طبخ ذبيحتك مع أرز الزربيان المتبّل.'.self::COOK_AR, 'Your lamb cooked with spiced zurbian rice.'.self::COOK_EN],
        'Lamb Cooking As Madfoon' => ['طبخ ذبيحتك مدفونة في الحفرة على الطريقة التقليدية.'.self::COOK_AR, 'Your lamb cooked madfoon style, buried in a pit the traditional way.'.self::COOK_EN],
        'Lamb Cooking As Mukalkal' => ['طبخ ذبيحتك مقلقلة: قطع صغيرة مقلية بالبصل والتوابل.'.self::COOK_AR, 'Your lamb cooked mukalkal style: small pieces fried with onion and spices.'.self::COOK_EN],
        'Lamb Cooking As Madhbi' => ['طبخ ذبيحتك مشوية على الحجر على طريقة المظبي.'.self::COOK_AR, 'Your lamb grilled madhbi style on hot stones.'.self::COOK_EN],
        // lamb
        'Mandi Lamb' => ['لحم ضأن مطهو ببطء في التنور على طريقة المندي، يُقدَّم مع أرز المندي.', 'Lamb slow-cooked mandi style in the tannour, served with mandi rice.'],
        'Madfoon Lamb' => ['لحم ضأن مطهو مدفونًا حتى يذوب طراوة، يُقدَّم مع الأرز.', 'Lamb cooked madfoon style until very tender, served with rice.'],
        'Madhbi Lamb' => ['لحم ضأن مشوي على الحجر الساخن بقشرة ذهبية، يُقدَّم مع الأرز.', 'Lamb grilled on hot stones until golden, served with rice.'],
        'Zirbyan Lamb' => ['لحم ضأن مطهو مع أرز الزربيان المتبّل بالزعفران.', 'Lamb cooked with zurbian rice spiced with saffron.'],
        'Bukhari Lamb' => ['لحم ضأن مع الأرز البخاري المطهو بالجزر والزبيب.', 'Lamb with Bukhari rice cooked with carrot and raisins.'],
        'Hashi Lamb' => ['لحم حاشي (قعود) طري مطهو بالتوابل، يُقدَّم مع الأرز.', 'Tender young camel meat cooked with spices, served with rice.'],
        'Haneez Lamb' => ['لحم ضأن حنيذ مطهو ببطء على الطريقة اليمنية، يُقدَّم مع الأرز.', 'Lamb haneeth, slow-cooked Yemeni style, served with rice.'],
        'Tanoor Lamb' => ['لحم ضأن مشوي في التنور حتى ينضج، يُقدَّم مع الأرز.', 'Lamb roasted in the tannour, served with rice.'],
        'Mukalkal Lamb' => ['قطع لحم ضأن صغيرة مقلية بالبصل والتوابل، تُقدَّم مع الأرز.', 'Small pieces of lamb fried with onion and spices, served with rice.'],
        'Burma Lamb' => ['لحم ضأن مطهو في البرمة (قدر الفخار) مع التوابل، يُقدَّم مع الأرز.', 'Lamb cooked in a clay pot with spices, served with rice.'],
        'Waslah Lamb' => ['قطعة لحم ضأن مع الأرز، وجبة لشخص واحد.', 'A piece of lamb with rice, a meal for one.'],
        'Head with rice' => ['رأس خروف مطهو مع الأرز.', 'Lamb head cooked and served with rice.'],
        'Harees Lamb' => ['هريس القمح واللحم المطهو ببطء حتى يصبح ناعمًا، اختر حجم الصحن.', 'Wheat and lamb slow-cooked until smooth; choose the size of the plate.'],
        // chicken
        'Whole Stuffed Chicken' => ['دجاجة كاملة محشوة بالأرز والمكسرات والتوابل.', 'A whole chicken stuffed with rice, nuts and spices.'],
        'Mandi Chicken' => ['نصف دجاجة مطهوة في التنور على طريقة المندي، تُقدَّم مع أرز المندي.', 'Half a chicken cooked mandi style in the tannour, served with mandi rice.'],
        'Madhbi Chicken' => ['نصف دجاجة مشوية على الحجر الساخن، تُقدَّم مع الأرز.', 'Half a chicken grilled on hot stones, served with rice.'],
        'Madfoon Chicken' => ['نصف دجاجة مطهوة مدفونة حتى تطرى، تُقدَّم مع الأرز.', 'Half a chicken cooked madfoon style until tender, served with rice.'],
        'Bukhari Chicken' => ['نصف دجاجة مع الأرز البخاري المطهو بالجزر والزبيب.', 'Half a chicken with Bukhari rice cooked with carrot and raisins.'],
        'Haneeth Chicken' => ['نصف دجاجة حنيذ مطهوة ببطء على الطريقة اليمنية، تُقدَّم مع الأرز.', 'Half a chicken haneeth, slow-cooked Yemeni style, served with rice.'],
        'Mukalkal Chicken' => ['قطع دجاج مقلية بالبصل والتوابل.', 'Pieces of chicken fried with onion and spices.'],
        'Burma Chicken' => ['نصف دجاجة مطهوة في البرمة (قدر الفخار) مع التوابل، تُقدَّم مع الأرز.', 'Half a chicken cooked in a clay pot with spices, served with rice.'],
        // fish
        'Suprem Fish' => ['سمك سبريم مقلي أو مشوي بالتوابل، يُقدَّم مع الأرز.', 'Spiced suprem fish, served with rice.'],
        'Hamour Fish' => ['سمك هامور طازج متبّل، يُقدَّم مع الأرز.', 'Fresh spiced hamour, served with rice.'],
        'Kingfish' => ['سمك كنعد متبّل، يُقدَّم مع الأرز.', 'Spiced kingfish, served with rice.'],
        'Salmon Fish' => ['سمك سلمون متبّل، يُقدَّم مع الأرز.', 'Spiced salmon, served with rice.'],
        // rice
        'Mandi Rice' => ['صحن أرز مندي بالتوابل ونكهة التنور.', 'A plate of spiced mandi rice.'],
        'Zirbyan Rice' => ['صحن أرز زربيان بالزعفران والبهارات.', 'A plate of zurbian rice with saffron and spices.'],
        'Kabsah Rice' => ['صحن أرز كبسة بالطماطم والبهارات.', 'A plate of kabsa rice with tomato and spices.'],
        'Bukhari Rice' => ['صحن أرز بخاري بالجزر والزبيب.', 'A plate of Bukhari rice with carrot and raisins.'],
        'Beshawer Rice' => ['صحن أرز بشاور بالتوابل.', 'A plate of spiced Beshawer rice.'],
        // salads
        'Arugula Salad' => ['جرجير طازج مع الطماطم والليمون وزيت الزيتون.', 'Fresh arugula with tomato, lemon and olive oil.'],
        'Arabic Salad' => ['خيار وطماطم وبصل وخس مقطّع ناعمًا، بالليمون وزيت الزيتون.', 'Finely chopped cucumber, tomato, onion and lettuce with lemon and olive oil.'],
        'Fatoush Salad' => ['خضار طازجة مع الخبز المحمّص ودبس الرمان والسماق.', 'Fresh vegetables with toasted bread, pomegranate molasses and sumac.'],
        // sweets
        'Kunafa Cream' => ['كنافة ساخنة محشوة بالقشطة ومسقية بالقطر.', 'Warm kunafa filled with cream and soaked in syrup.'],
        'Kunafa Cheese' => ['كنافة ساخنة محشوة بالجبن ومسقية بالقطر.', 'Warm kunafa filled with cheese and soaked in syrup.'],
        'Kunafa Mix' => ['كنافة ساخنة محشوة بالجبن والقشطة معًا.', 'Warm kunafa filled with both cheese and cream.'],
        // drinks
        'Yogurt Cucumber' => ['لبن روب بارد مع الخيار.', 'Cold yogurt with cucumber.'],
        'Yogurt Normal' => ['لبن روب بارد.', 'Cold plain yogurt.'],
        'Cold Drinks' => ['مشروب غازي بارد.', 'A cold soft drink.'],
        'Water Small' => ['عبوة ماء صغيرة.', 'A small bottle of water.'],
        'Water Large' => ['عبوة ماء كبيرة.', 'A large bottle of water.'],
        'Big Cola' => ['كولا بارد، الحجم الكبير.', 'Cold cola, large size.'],
        'Medium Cola' => ['كولا بارد، الحجم الوسط.', 'Cold cola, medium size.'],
    ];

    /** [ar, en] for a dish, or null. "X (no rice)" gets X's description with a note that it comes without rice. */
    public static function for(string $nameEn): ?array
    {
        if (isset(self::ALL[$nameEn])) return self::ALL[$nameEn];
        if (str_ends_with($nameEn, ' (no rice)') && ($d = self::ALL[substr($nameEn, 0, -10)] ?? null)) {
            $ar = preg_replace('/،? ?(يُقدَّم|تُقدَّم) مع (أرز المندي|الأرز)\.$/u', '.', $d[0]);
            $en = preg_replace('/, served with (mandi )?rice\.$/', '.', $d[1]);
            return [rtrim($ar, '.').'، دون أرز.', rtrim($en, '.').', without rice.'];
        }
        return null;
    }

    /** Fill in empty descriptions (and the old one-line banquet text); text the owner wrote stays. */
    public static function fill(): void
    {
        foreach (DB::table('items')->get(['id', 'name_en', 'description_ar', 'description_en']) as $i) {
            $d = self::for($i->name_en);
            if (! $d) continue;
            $set = [];
            if (blank($i->description_ar) || $i->description_ar === self::OLD_BANQUET) $set['description_ar'] = $d[0];
            if (blank($i->description_en) || $i->description_en === self::OLD_BANQUET_EN) $set['description_en'] = $d[1];
            if ($set) DB::table('items')->where('id', $i->id)->update($set + ['updated_at' => now()]);
        }
    }
}
