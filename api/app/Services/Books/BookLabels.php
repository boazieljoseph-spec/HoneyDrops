<?php

namespace App\Services\Books;

/**
 * Text used in the generated monthly book, in each supported language.
 * Add a language here when it needs its own book labels and date names.
 */
class BookLabels
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private const LANGUAGES = [
        'en' => [
            'brand' => 'Honey Drops',
            'brand_sub' => 'For every soul',
            'months' => [
                'January', 'February', 'March', 'April', 'May', 'June',
                'July', 'August', 'September', 'October', 'November', 'December',
            ],
            'weekdays' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            'editor_kicker' => "FROM THE EDITOR'S DESK",
            'editor_title' => "From the Editor's Desk",
            'read_label' => 'Read:',
            'prayer_label' => 'PRAYER',
            'publisher_label' => 'Published by',
            'publisher' => 'El-Shaddai Literature Ministries Trust, Chennai - 600059, INDIA.',
            'back_title' => 'Contact us',
            'address_label' => 'Address',
            'phone_label' => 'Phone',
            'website_label' => 'Website',
            'email_label' => 'Email',
            'address' => 'The Editor, Honey Drops for Every Soul, 7, Aarthi Nagar, First Street, E. Tambaram, Chennai - 600059.',
        ],
        'ta' => [
            'brand' => 'தெளிதேன் துளிகள்',
            'brand_sub' => 'Thelithen Thuligal',
            'months' => [
                'ஜனவரி', 'பிப்ரவரி', 'மார்ச்', 'ஏப்ரல்', 'மே', 'ஜூன்',
                'ஜூலை', 'ஆகஸ்ட்', 'செப்டம்பர்', 'அக்டோபர்', 'நவம்பர்', 'டிசம்பர்',
            ],
            'weekdays' => ['ஞாயிறு', 'திங்கள்', 'செவ்வாய்', 'புதன்', 'வியாழன்', 'வெள்ளி', 'சனி'],
            'editor_kicker' => 'ஆசிரியர் பணியிடத்திலிருந்து',
            'editor_title' => 'ஆசிரியர் பணியிடத்திலிருந்து',
            'read_label' => 'வாசிக்க:',
            'prayer_label' => 'ஜெபம்',
            'publisher_label' => 'வெளியிடுவார்',
            'publisher' => 'எல்-ஷடாய் இலக்கிய ஊழியங்கள், சென்னை - 600059, இந்தியா.',
            'back_title' => 'எங்கள் முகவரி',
            'address_label' => 'முகவரி',
            'phone_label' => 'தொடர்புக்கு',
            'website_label' => 'இணையதளம்',
            'email_label' => 'மின்னஞ்சல்',
            'address' => 'ஆசிரியர், தெளிதேன் துளிகள், 7, ஆர்த்தி நகர், முதல் தெரு, கிழக்கு தாம்பரம், சென்னை - 600059.',
        ],
        'te' => [
            'brand' => 'తేనె బిందువులు',
            'brand_sub' => 'Honey Drops',
            'months' => [
                'జనవరి', 'ఫిబ్రవరి', 'మార్చి', 'ఏప్రిల్', 'మే', 'జూన్',
                'జులై', 'ఆగస్టు', 'సెప్టెంబర్', 'అక్టోబర్', 'నవంబర్', 'డిసెంబర్',
            ],
            'weekdays' => ['ఆదివారం', 'సోమవారం', 'మంగళవారం', 'బుధవారం', 'గురువారం', 'శుక్రవారం', 'శనివారం'],
            'editor_kicker' => 'సంపాదకుడి డెస్క్ నుండి',
            'editor_title' => 'సంపాదకుడి డెస్క్ నుండి',
            'read_label' => 'చదవండి:',
            'prayer_label' => 'ప్రార్థన',
            'publisher_label' => 'ప్రచురణకర్త',
            'publisher' => 'ఎల్-షద్దాయ్ సాహిత్య సేవలు, చెన్నై - 600059, ఇండియా.',
            'back_title' => 'మా చిరునామా',
            'address_label' => 'చిరునామా',
            'phone_label' => 'ఫోన్',
            'website_label' => 'వెబ్‌సైట్',
            'email_label' => 'ఇమెయిల్',
            'address' => 'సంపాదకుడు, తేనె బిందువులు, 7, ఆరతి నగర్, ఫస్ట్ స్ట్రీట్, తూర్పు తాంబరం, చెన్నై - 600059.',
        ],
        'hi' => [
            'brand' => 'मधु बूँदें',
            'brand_sub' => 'Honey Drops',
            'months' => [
                'जनवरी', 'फरवरी', 'मार्च', 'अप्रैल', 'मई', 'जून',
                'जुलाई', 'अगस्त', 'सितंबर', 'अक्टूबर', 'नवंबर', 'दिसंबर',
            ],
            'weekdays' => ['रविवार', 'सोमवार', 'मंगलवार', 'बुधवार', 'गुरुवार', 'शुक्रवार', 'शनिवार'],
            'editor_kicker' => 'संपादक की मेज से',
            'editor_title' => 'संपादक की मेज से',
            'read_label' => 'पढ़ें:',
            'prayer_label' => 'प्रार्थना',
            'publisher_label' => 'प्रकाशक',
            'publisher' => 'एल-शद्दै साहित्य सेवाएँ, चेन्नई - 600059, भारत।',
            'back_title' => 'हमारा पता',
            'address_label' => 'पता',
            'phone_label' => 'फ़ोन',
            'website_label' => 'वेबसाइट',
            'email_label' => 'ईमेल',
            'address' => 'संपादक, मधु बूँदें, 7, आरती नगर, प्रथम गली, पूर्व तांबरम, चेन्नई - 600059।',
        ],
    ];

    /**
     * @return array<string, mixed>
     */
    public function get(?string $language): array
    {
        $code = strtolower(trim((string) $language));

        return self::LANGUAGES[$code] ?? self::LANGUAGES['en'];
    }

    public function month(string $language, int $month): string
    {
        $months = $this->get($language)['months'];

        return (string) ($months[$month - 1] ?? '');
    }

    public function weekday(string $language, int $dayOfWeek): string
    {
        $weekdays = $this->get($language)['weekdays'];

        return (string) ($weekdays[$dayOfWeek] ?? '');
    }
}
