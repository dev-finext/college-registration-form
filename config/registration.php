<?php

/*
|--------------------------------------------------------------------------
| Registration form configuration
|--------------------------------------------------------------------------
|
| Branches, majors and recipient emails are supplied by the college.
| Emails never reach the browser - only branch ids and names do.
|
| MAIL ROUTING (2026-11-23): delivery is now wired to real SMTP. Outside
| production, every registration email is redirected to 'test_recipient'
| instead of the branch - see RegistrationController::store(). Only in
| production does it go to the branch's own 'emails' below, which
| are the college's real mailboxes (from "רשימת שלוחות + מגמות (1).xlsx").
| Eilat had no address on that list, so it falls back to the college's
| general info address until Irena sends one.
|
*/

$collegeInfoEmail = 'minhalk@college.org.il';

// Legal text for the commitment step - kept as a variable (rather than inline
// in the return array) so commitment_confirm below can count the clauses
// instead of hardcoding "1-26" and drifting the next time one is added.
$clauses = [
    'הנני מתחייב להסדיר תשלום שכר לימוד תוך 14 ימים מעת ההרשמה ועד חודשיים לפני תחילת הלימודים – לפי המוקדם.',
    'ביטול השתתפות בלימודים ייכנס לתוקף רק מיום קבלת הודעה בכתב על גבי טופס הפסקת לימודים במזכירות המכללה.',
    'המכללה רשאית, לפי שיקול דעתה, שלא לפתוח מגמה — ובמקרה זה יוחזרו כל התשלומים ששולמו, כולל דמי פתיחת תיק.',
    'שקים שנמסרו כהסדר תשלום יישמרו/ייפרעו כמוסכם.',
    'שקים שיחזרו כבלתי נפרעים יחייבו בתשלום עמלת בנק ועמלת מכללה.',
    'חיוב סטודנט שהפסיק לימודיו יבוצע לפי טבלת החיוב המדורגת (ראו טבלה) ולפי נוהלי מה"ט.',
    'דמי פתיחת תיק ורישום אינם ניתנים להחזר, אלא אם המכללה עצמה מבטלת את הלימודים.',
    'הרישום הוא כמועמד/ת עד הצגת תעודת השכלה או ציונים מתאימים לדרישות הקבלה של מה"ט.',
    'סטודנט שהתקבל שלא מן המניין ישלים את התחייבויותיו עד תום שנת הלימודים הראשונה.',
    'נדרשת נוכחות של 80% לפחות מהשיעורים, היעדרות מסיבות מוצדקות בלבד; אחרת עלולה להישלל הזכות לגשת לבחינות ו/או לקבל דיפלומה.',
    'יש לעמוד בכל המטלות שנקבעו על ידי המרצה, לרבות ציון עובר בכל הבחינות.',
    'לא תהיה כל תביעה כלפי המכללה בשל אי הכללה ברשימת נבחנים או אי קבלת תעודת גמר בשל אי עמידה בתנאי מה"ט.',
    'לפי נוהל "התיישנות" של מה"ט, יש להשלים את כל לימודי המסלול, כולל פרויקט גמר, תוך 7 שנים ממועד תחילת הלימודים.',
    'סטודנטים הזקוקים להתאמות בבחינה (לקויות למידה, קשב וריכוז, מוגבלות פיזית/רפואית) יפנו למרכז התמיכה מיד עם הקבלה ולא יאוחר מחודש מתחילת הסמסטר.',
    'העתקי התעודות שנמסרו וימסרו יישארו בתיק האישי במכללה.',
    'הפרטים בטופס זה יוזנו וינוהלו במחשבי המכללה למטרות ניהול.',
    'חלק מהנתונים עשויים להיות מועברים להנהלת המכללה, מוסדותיה ולרשויות הבוחנות במסגרת ניהול מערכות כספיות ומידע בלבד.',
    'באחריות הסטודנט למסור ולעדכן טלפון נייד ודוא"ל עדכניים; אי מסירתם/עדכונם משמעו ויתור על טענה בדבר אי קבלת הודעות.',
    'בהתאם לתקנות הביטוח הלאומי, יועברו פרטים אישיים למוסד לביטוח לאומי לשם קביעת התעריף המוזל לסטודנט.',
    'חתימה על כתב התחייבות זה מבטלת כל הבנה או הסכמה קודמת בעניין.',
    'סמכות השיפוט הייחודית בכל עניין הקשור להסכם זה נתונה לבתי המשפט בתל אביב ובירושלים.',
    'המכללה רשאית לצלם באקראי תלמידים במהלך הקורס לשם פרסום; ניתן לפנות ולבקש הסרת תמונה.',
    'ציונים יועברו למה"ט לפי דרישתו, לבחינת עמידה בתנאי הקבלה.',
    'הנדסאי מכשור רפואי: תיאום ההתנסות המעשית הוא באחריות המכללה בשנה השלישית בלבד; לאחריה — באחריות הסטודנט.',
    'הנדסאי מכשור רפואי: יש לקבל את החיסונים הנדרשים לפי נהלי בתי החולים כתנאי לתחילת ההתנסות המעשית.',
    'ידוע לי שהלימודים מתקיימים במתכונת פרונטלית וכי ייתכנו מספר מפגשים או קורסים באופן מקוון, בשיעור שלא יעלה על 25%.',
];

return [

    'college_name' => 'המכללה למינהל — בית הספר להנדסאים',
    'form_title' => 'טופס רישום להנדסאים',

    // Branding and contact details, as published on college.org.il.
    'brand' => [
        'site_url' => 'https://college.org.il/',
        // Copied from college.org.il (2026-10-19). The PDF and email use resources/images/college-logo.png.
        'logo' => 'assets/img/college-logo.png',
        'phone' => '*5030',
        'email' => $collegeInfoEmail,
        'address' => 'החשמל 18, תל אביב',
    ],

    // Public UI demo: the form never posts to the server.
    'demo' => (bool) env('REGISTRATION_DEMO', false),

    // Outside production (local, testing, staging), every registration email
    // is redirected here instead of the branch - see recipientsFor() in
    // RegistrationController. Never reached in automated tests (Mail::fake()).
    'test_recipient' => env('REGISTRATION_TEST_RECIPIENT', 'avichai+college@finext.co.il'),

    // How long the candidate's progress is kept in their browser.
    'storage_ttl_days' => 365,

    // Optional certificate/discharge uploads (items 6-7). The email is the
    // only copy, so these limits exist to keep the message well under
    // Mailgun's 25MB cap (base64 adds ~37%) and under a typical college
    // mailbox's own, often stricter, limit.
    'uploads' => [
        'allowed_extensions' => ['pdf', 'jpg', 'jpeg', 'png'],
        'max_file_kb' => 5120, // 5MB per file
        'max_total_kb' => 10240, // 10MB combined across all attached files
        'max_certificates' => 3,
    ],

    // How the PDF card prints an optional field the candidate left empty.
    'pdf_empty_label' => '—',

    // Anti-flood: per-IP limit, and a window that blocks re-sending
    // the same candidate + branch + major.
    'rate_per_hour' => (int) env('REGISTRATION_RATE_PER_HOUR', 10),
    'duplicate_window_minutes' => 10,

    // Branches from the college's list ("רשימת שלוחות + מגמות (1).xlsx", 2026-11-18), in its order.
    'branches' => [
        'haifa' => [
            'name' => 'חיפה',
            'emails' => ['yuvalbe@college.org.il', 'yoavsp@college.org.il', 'linoyov@college.org.il', 'limorc@college.org.il', 'etikl@college.org.il', 'britco@college.org.il', 'amitha@college.org.il', 'infodesk25@college.org.il', 'maayanc2@college.org.il'],
        ],
        'petah-tikva' => [
            'name' => 'פתח תקווה',
            'emails' => ['shiranco@college.org.il', 'sabrinac@college.org.il', 'limorna@college.org.il', 'mayal@college.org.il', 'infodesk25@college.org.il', 'maayanc2@college.org.il'],
        ],
        'rishon' => [
            'name' => 'ראשון לציון',
            'emails' => ['mayal@college.org.il', 'yudita@college.org.il', 'nuritni@college.org.il', 'janetc@college.org.il', 'avivas@college.org.il', 'osnatr@college.org.il', 'infodesk25@college.org.il', 'maayanc2@college.org.il'],
        ],
        'ashdod' => [
            'name' => 'אשדוד',
            'emails' => ['dinaer@college.org.il', 'etiar@college.org.il', 'ritash@college.org.il', 'nofarm@college.org.il', 'zinaro@college.org.il', 'levanal@college.org.il', 'infodesk25@college.org.il', 'maayanc2@college.org.il'],
        ],
        'jerusalem' => [
            'name' => 'ירושלים',
            'emails' => ['anatw@college.org.il', 'infodesk25@college.org.il', 'maayanc2@college.org.il'],
        ],
        'eilat' => [
            'name' => 'אילת',
            // No address supplied for Eilat yet - falls back to the college's
            // general info address so a submission is never silently lost.
            'emails' => [$collegeInfoEmail],
        ],
    ],

    // Every branch offers every major (decided 2026-10-22, replacing the per-branch list).
    'majors' => ['מכונות', 'מכשור רפואי', 'תעשייה וניהול', 'אדריכלות ועיצוב פנים', 'הנדסאי בניין (אזרחית)', 'חשמל', 'תוכנה', 'מכינה טכנולוגית'],

    'start_terms' => ['סתיו', 'אביב'],
    'study_tracks' => ['בוקר', 'ערב'],
    'certificate_types' => ['בגרות מלאה', 'בגרות חלקית', '12 שנות לימוד', 'תעודת טכנאי', 'אחר'],
    // Shown when certificateType = 'בגרות חלקית', requiring the candidate to specify.
    'certificate_type_detail_trigger' => 'בגרות חלקית',
    'genders' => ['זכר', 'נקבה', 'אחר'],
    'service_types' => ['צה"ל', 'שירות לאומי', 'לא'],
    'info_sources' => ['אתר המכללה', 'גוגל', 'פייסבוק / אינסטגרם', 'חבר/ה או בן/בת משפחה', 'יום פתוח', 'אחר'],
    'countries' => ['ישראל', 'רוסיה', 'אוקראינה', 'אתיופיה', 'ארצות הברית', 'צרפת', 'ארגנטינה', 'בלארוס', 'בריטניה'],

    /*
    | Legal text - supplied by the college and under its responsibility.
    | Shared by the form and the PDF so both always match.
    */
    'tuition_text' => 'שכר הלימוד במלואו (שייקבע בנהלי מה"ט) + 200 ₪ דמי פתיחת תיק ורישום',

    'declaration' => 'אני החתום/ה מטה, מאשר/ת כי הפרטים שמסרתי לעיל נכונים, ומתחייב/ת — לאחר קבלתי ללימודים — למלא אחר נהלי המכללה למינהל, לרבות המצאת כל התעודות הנדרשות ותשלום שכר הלימוד במלואו כמפורט לעיל.',

    'clauses' => $clauses,

    'charge_table' => [
        ['ממועד פתיחת תיק ורישום ועד יום תחילת הקורס', 'חיוב בסך 500 ₪'],
        ['ממועד תחילת הלימודים ועד 90 יום', '50% משכר הלימוד (דמי בחינות גמר והגנת פרויקט יוחזרו)'],
        ['לאחר 90 יום מתחילת הלימודים', '100% משכר הלימוד (דמי בחינות גמר והגנת פרויקט יוחזרו)'],
    ],

    'commitment_confirm' => 'קראתי, הבנתי ואני מאשר/ת את כל תנאי כתב ההתחייבות וסעיפים 1–'.count($clauses).' כמפורט לעיל.',

    'consent_placement' => 'אני מאשר/ת למכללה להעביר את פרטיי האישיים (שם וטלפון) לחברות כוח אדם למטרות השמה, ללא כל תשלום מצדי.',

    'consent_messages' => 'אני מאשר/ת קבלת הודעות/SMS ודוא"ל בנושאים שונים וביניהם (אך לא רק): הודעות מידע ממה"ט (בדבר החזרים כספיים וכדומה) או הודעות מידע של המכללה (מידע, קורסים, מבצעים, ציונים ומועדי בחינות) לטלפון הנייד שלי.',

    'waiver_text' => 'אני הח"מ נותן/ת בזאת רשות למשרד החינוך למסור למנהל/ת המחלקה הפדגוגית במה"ט את ציוני הבגרות שלי במקצועות הבאים, לצורך בדיקת עמידתי בתנאי הקבלה למסלול הכשרת הנדסאים שבפיקוח מה"ט:',

    'waiver_subjects' => [
        'waiverMath' => 'מתמטיקה (3 יח\' ומעלה)',
        'waiverEnglish' => 'אנגלית (3 יח\' ומעלה)',
        'waiverHebrew' => 'עברית (2 יח\' ומעלה)',
    ],

    'waiver_confirm' => 'אני מאשר/ת את ויתור הסודיות כמפורט לעיל.',

    'privacy_policy_url' => 'https://college.org.il/%D7%94%D7%A6%D7%94%D7%A8%D7%AA-%D7%9E%D7%93%D7%99%D7%A0%D7%99%D7%95%D7%AA-%D7%A4%D7%A8%D7%98%D7%99%D7%95%D7%AA/',

    'privacy_policy_confirm' => 'קראתי ואני מאשר/ת את',

];
