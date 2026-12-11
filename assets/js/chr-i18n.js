(function () {
  if (window.__chrI18nInit) return;
  window.__chrI18nInit = true;

  var STORAGE_KEY = 'chr_lang';
  var SUPPORTED = ['en', 'hi', 'gu'];

  // Comprehensive English -> Hindi (hi) & Gujarati (gu) dictionary
  // Keys are trimmed English strings (case-insensitive fallback also supported).
  var DICT = {
    // App & Auth
    'Community Health Record System': {
      hi: 'सामुदायिक स्वास्थ्य रिकॉर्ड प्रणाली',
      gu: 'સમુદાય આરોગ્ય રેકોર્ડ સિસ્ટમ'
    },
    'Community Health Record System (CHR)': {
      hi: 'सामुदायिक स्वास्थ्य रिकॉर्ड प्रणाली (CHR)',
      gu: 'સમુદાય આરોગ્ય રેકોર્ડ સિસ્ટમ (CHR)'
    },
    'Sign in to your account': {
      hi: 'अपने खाते में साइन इन करें',
      gu: 'તમારા ખાતામાં સાઇન ઇન કરો'
    },
    'Login': { hi: 'लॉगिन', gu: 'લૉગિન' },
    'Sign In': { hi: 'साइन इन करें', gu: 'સાઇન ઇન કરો' },
    'Logout': { hi: 'लॉगआउट', gu: 'લૉગઆઉટ' },
    'Email': { hi: 'ईमेल', gu: 'ઇમેઇલ' },
    'Email Address *': { hi: 'ईमेल पता *', gu: 'ઇમેઇલ સરનામું *' },
    'Password': { hi: 'पासवर्ड', gu: 'પાસવર્ડ' },
    'Password *': { hi: 'पासवर्ड *', gu: 'પાસવર્ડ *' },
    'Full Name *': { hi: 'पूरा नाम *', gu: 'પૂરું નામ *' },
    'Address': { hi: 'पता', gu: 'સરનામું' },
    'Phone': { hi: 'फ़ोन', gu: 'ફોન' },
    'Mobile Number (Country Format) *': {
      hi: 'मोबाइल नंबर (देश प्रारूप) *',
      gu: 'મોબાઇલ નંબર (દેશ મુજબ) *'
    },
    'Patient Registration': {
      hi: 'रोगी पंजीकरण',
      gu: 'દર્દી નોંધણી'
    },
    'Join the Community Health Record System': {
      hi: 'सामुदायिक स्वास्थ्य रिकॉर्ड प्रणाली से जुड़ें',
      gu: 'સમુદાય આરોગ્ય રેકોર્ડ સિસ્ટમમાં જોડાઓ'
    },
    'Complete Registration': {
      hi: 'पंजीकरण पूरा करें',
      gu: 'નોંધણી પૂર્ણ કરો'
    },
    'Register Hospital / Laboratory': {
      hi: 'अस्पताल / प्रयोगशाला पंजीकृत करें',
      gu: 'હોસ્પિટલ / લેબોરેટરી નોંધણી કરો'
    },
    'Register Doctor': {
      hi: 'डॉक्टर पंजीकृत करें',
      gu: 'ડૉક્ટર નોંધણી કરો'
    },
    'New Patient? Create Account →': {
      hi: 'नए रोगी? खाता बनाएं →',
      gu: 'નવા દર્દી? ખાતું બનાવો →'
    },
    'Register Hospital or Laboratory →': {
      hi: 'अस्पताल या प्रयोगशाला पंजीकृत करें →',
      gu: 'હોસ્પિટલ અથવા લેબોરેટરી નોંધણી કરો →'
    },
    'Affiliated Doctor? Register →': {
      hi: 'संबद्ध डॉक्टर? पंजीकरण करें →',
      gu: 'સંલગ્ન ડૉક્ટર? નોંધણી કરો →'
    },
    'Privacy Policy': {
      hi: 'गोपनीयता नीति',
      gu: 'ગોપનીયતા નીતિ'
    },
    'Privacy Policy →': {
      hi: 'गोपनीयता नीति →',
      gu: 'ગોપનીયતા નીતિ →'
    },
    'Privacy Notice & DPDP Act 2023 Rights →': {
      hi: 'गोपनीयता सूचना और DPDP अधिनियम 2023 अधिकार →',
      gu: 'ગોપનીયતા સૂચના અને DPDP અધિનિયમ 2023 અધિકારો →'
    },
    'Already have an account? Login': {
      hi: 'पहले से खाता है? लॉगिन करें',
      gu: 'પહેલેથી ખાતું છે? લૉગિન કરો'
    },
    'Already registered? Login': {
      hi: 'पहले से पंजीकृत हैं? लॉगिन करें',
      gu: 'પહેલેથી નોંધાયેલા છો? લૉગિન કરો'
    },
    'Back to Login': { hi: 'लॉगिन पर वापस जाएं', gu: 'લૉગિન પર પાછા જાઓ' },
    'Back to Dashboard': { hi: 'डैशबोर्ड पर वापस जाएं', gu: 'ડેશબોર્ડ પર પાછા જાઓ' },
    'Back': { hi: 'वापस', gu: 'પાછા' },
    'Save': { hi: 'सहेजें', gu: 'સાચવો' },
    'Submit': { hi: 'जमा करें', gu: 'સબમિટ કરો' },
    'Cancel': { hi: 'रद्द करें', gu: 'રદ કરો' },
    'Close': { hi: 'बंद करें', gu: 'બંધ કરો' },
    'Delete': { hi: 'हटाएं', gu: 'કાઢી નાખો' },
    'Delete Account': { hi: 'खाता हटाएं', gu: 'ખાતું કાઢી નાખો' },
    'Edit': { hi: 'संपादित करें', gu: 'સંપાદિત કરો' },
    'Update': { hi: 'अपडेट करें', gu: 'અપડેટ કરો' },
    'Search': { hi: 'खोजें', gu: 'શોધો' },
    'Filter': { hi: 'फ़िल्टर', gu: 'ફિલ્ટર' },
    'View': { hi: 'देखें', gu: 'જુઓ' },
    'Details': { hi: 'विवरण', gu: 'વિગતો' },
    'File': { hi: 'फ़ाइल', gu: 'ફાઇલ' },
    'Download': { hi: 'डाउनलोड करें', gu: 'ડાઉનલોડ કરો' },
    'Upload': { hi: 'अपलोड करें', gu: 'અપલોડ કરો' },

    // Navigation & Dashboards
    'Patient Dashboard': { hi: 'रोगी डैशबोर्ड', gu: 'દર્દી ડેશબોર્ડ' },
    'Doctor Dashboard': { hi: 'डॉक्टर डैशबोर्ड', gu: 'ડૉક્ટર ડેશબોર્ડ' },
    'Hospital Management': { hi: 'अस्पताल प्रबंधन', gu: 'હોસ્પિટલ મેનેજમેન્ટ' },
    'Laboratory Dashboard': { hi: 'प्रयोगशाला डैशबोर्ड', gu: 'લેબોરેટરી ડેશબોર્ડ' },
    'Admin Dashboard': { hi: 'प्रशासक डैशबोर्ड', gu: 'એડમિન ડેશબોર્ડ' },
    'Dashboard': { hi: 'डैशबोर्ड', gu: 'ડેશબોર્ડ' },
    'Quick Actions': { hi: 'त्वरित कार्य', gu: 'ઝડપી ક્રિયાઓ' },
    'Profile': { hi: 'प्रोफ़ाइल', gu: 'પ્રોફાઇલ' },
    'Edit Profile': { hi: 'प्रोफ़ाइल संपादित करें', gu: 'પ્રોફાઇલ સંપાદિત કરો' },
    'My Prescriptions': { hi: 'मेरे नुस्खे', gu: 'મારા પ્રિસ્ક્રિપ્શન' },
    'Prescriptions': { hi: 'नुस्खे', gu: 'પ્રિસ્ક્રિપ્શન' },
    'Active Prescriptions & Reminders': {
      hi: 'सक्रिय नुस्खे और रिमाइंडर',
      gu: 'સક્રિય પ્રિસ્ક્રિપ્શન અને રિમાઇન્ડર્સ'
    },
    'Medicine Reminders': { hi: 'दवा रिमाइंडर', gu: 'દવા રિમાઇન્ડર્સ' },
    'Add Record': { hi: 'रिकॉर्ड जोड़ें', gu: 'રેકોર્ડ ઉમેરો' },
    'Recent Records': { hi: 'हाल के रिकॉर्ड', gu: 'તાજેતરના રેકોર્ડ્સ' },
    'Medical Records': { hi: 'चिकित्सा रिकॉर्ड', gu: 'તબીબી રેકોર્ડ્સ' },
    'Hospitals & Labs': { hi: 'अस्पताल और प्रयोगशालाएं', gu: 'હોસ્પિટલો અને લેબ્સ' },
    'Find Doctor': { hi: 'डॉक्टर खोजें', gu: 'ડૉક્ટર શોધો' },
    'Book Appointment': { hi: 'अपॉइंटमेंट बुक करें', gu: 'એપોઇન્ટમેન્ટ બુક કરો' },
    'Lab Test': { hi: 'लैब टेस्ट', gu: 'લેબ ટેસ્ટ' },
    'Lab Reports': { hi: 'लैब रिपोर्ट', gu: 'લેબ રિપોર્ટ્સ' },
    'Reports': { hi: 'रिपोर्ट', gu: 'રિપોર્ટ્સ' },
    'Notifications': { hi: 'सूचनाएं', gu: 'સૂચનાઓ' },
    'Privacy & DPDP Rights': {
      hi: 'गोपनीयता और DPDP अधिकार',
      gu: 'ગોપનીયતા અને DPDP અધિકારો'
    },
    'Add Doctor': { hi: 'डॉक्टर जोड़ें', gu: 'ડૉક્ટર ઉમેરો' },
    'Map View': { hi: 'मानचित्र दृश्य', gu: 'નકશા દૃશ્ય' },
    'Settings': { hi: 'सेटिंग्स', gu: 'સેટિંગ્સ' },

    // Appointments & Tokens
    'My Appointments': { hi: 'मेरे अपॉइंटमेंट', gu: 'મારી એપોઇન્ટમેન્ટ્સ' },
    'View and manage your doctor or lab appointments.': {
      hi: 'अपने डॉक्टर या लैब अपॉइंटमेंट देखें और प्रबंधित करें।',
      gu: 'તમારી ડૉક્ટર અથવા લેબ એપોઇન્ટમેન્ટ જુઓ અને મેનેજ કરો.'
    },
    'Doctor Appointments': { hi: 'डॉक्टर अपॉइंटमेंट', gu: 'ડૉક્ટર એપોઇન્ટમેન્ટ્સ' },
    'Lab Appointments': { hi: 'लैब अपॉइंटमेंट', gu: 'લેબ એપોઇન્ટમેન્ટ્સ' },
    'Your Appointments & Live Token': {
      hi: 'आपके अपॉइंटमेंट और लाइव टोकन',
      gu: 'તમારી એપોઇન્ટમેન્ટ અને લાઇવ ટોકન'
    },
    'Now Serving Your Token!': {
      hi: 'अब आपका टोकन चल रहा है!',
      gu: 'હવે તમારો ટોકન નંબર ચાલી રહ્યો છે!'
    },
    'Live Token': { hi: 'लाइव टोकन', gu: 'લાઇવ ટોકન' },
    'Your Token': { hi: 'आपका टोकन', gu: 'તમારો ટોકન' },
    'Running Token': { hi: 'चल रहा टोकन', gu: 'ચાલુ ટોકન' },
    'Update Token': { hi: 'टोकन अपडेट करें', gu: 'ટોકન અપડેટ કરો' },
    'Next Token': { hi: 'अगला टोकन', gu: 'આગળનો ટોકન' },
    'Accept': { hi: 'स्वीकार करें', gu: 'સ્વીકારો' },
    'Reject': { hi: 'अस्वीकार करें', gu: 'નકારો' },
    'Reschedule': { hi: 'पुनर्निर्धारित करें', gu: 'ફરીથી સમય નક્કી કરો' },
    'Pending': { hi: 'लंबित', gu: 'બાકી' },
    'Accepted': { hi: 'स्वीकृत', gu: 'સ્વીકૃત' },
    'Rejected': { hi: 'अस्वीकृत', gu: 'અસ્વીકૃત' },
    'Completed': { hi: 'पूर्ण', gu: 'પૂર્ણ' },
    'Cancelled': { hi: 'रद्द', gu: 'રદ' },
    'Scheduled': { hi: 'निर्धारित', gu: 'નિર્ધારિત' },
    'Appointment Date': { hi: 'अपॉइंटमेंट तिथि', gu: 'એપોઇન્ટમેન્ટ તારીખ' },
    'Select Hospital': { hi: 'अस्पताल चुनें', gu: 'હોસ્પિટલ પસંદ કરો' },
    'Select Doctor': { hi: 'डॉक्टर चुनें', gu: 'ડૉક્ટર પસંદ કરો' },
    'Reason / Symptoms': { hi: 'कारण / लक्षण', gu: 'કારણ / લક્ષણો' },
    'Operating Hours (Working Time)': {
      hi: 'कार्य समय (खुलने का समय)',
      gu: 'કામકાજનો સમય'
    },
    'Opening Time:': { hi: 'खुलने का समय:', gu: 'ખુલવાનો સમય:' },
    'Closing Time:': { hi: 'बंद होने का समय:', gu: 'બંધ થવાનો સમય:' },
    'GPS Map Coordinates': { hi: 'जीपीएस मानचित्र निर्देशांक', gu: 'GPS નકશા કોઓર્ડિનેટ્સ' },
    'Fetch Live GPS Location': {
      hi: 'लाइव जीपीएस लोकेशन प्राप्त करें',
      gu: 'લાઇવ GPS લોકેશન મેળવો'
    },
    'Latitude': { hi: 'अक्षांश (Latitude)', gu: 'અક્ષાંશ (Latitude)' },
    'Longitude': { hi: 'देशांतर (Longitude)', gu: 'રેખાંશ (Longitude)' },

    // DPDP Consent & Minor
    'Account holder is under 18 years of age (Minor — DPDP Act 2023 Section 9)': {
      hi: 'खाताधारक की आयु 18 वर्ष से कम है (नाबालिग — DPDP अधिनियम 2023 धारा 9)',
      gu: 'ખાતાધારકની ઉંમર 18 વર્ષથી ઓછી છે (સગીર — DPDP અધિનિયમ 2023 કલમ 9)'
    },
    'Parent / Lawful Guardian Full Name *': {
      hi: 'माता-पिता / वैध अभिभावक का पूरा नाम *',
      gu: 'માતાપિતા / કાયદેસરના વાલીનું પૂરું નામ *'
    },
    'Privacy Notice & Data Principal Rights': {
      hi: 'गोपनीयता सूचना और डेटा प्रिंसिपल अधिकार',
      gu: 'ગોપનીયતા સૂચના અને ડેટા પ્રિન્સિપાલ અધિકારો'
    },

    // PWA Prompt & Common Messages
    'No active prescriptions scheduled.': {
      hi: 'कोई सक्रिय नुस्खा निर्धारित नहीं है।',
      gu: 'કોઈ સક્રિય પ્રિસ્ક્રિપ્શન નિર્ધારિત નથી.'
    },
    'Specialization': { hi: 'विशेषज्ञता', gu: 'વિશેષતા' },
    'Qualification': { hi: 'योग्यता', gu: 'લાયકાત' },
    'Location': { hi: 'स्थान', gu: 'સ્થળ' },
    'Date': { hi: 'तिथि', gu: 'તારીખ' },
    'Status': { hi: 'स्थिति', gu: 'સ્થિતિ' },
    'Actions': { hi: 'कार्रवाई', gu: 'ક્રિયાઓ' },
    'Patient': { hi: 'रोगी', gu: 'દર્દી' },
    'Doctor': { hi: 'डॉक्टर', gu: 'ડૉક્ટર' },
    'Hospital': { hi: 'अस्पताल', gu: 'હોસ્પિટલ' },
    'Laboratory': { hi: 'प्रयोगशाला', gu: 'લેબોરેટરી' }
  };

  // Dynamic phrase patterns (prefix/label replacement preserving numbers/dates/names)
  var PATTERNS = [
    {
      re: /^Doctor Appointments\s*\((\d+)\)$/i,
      hi: function (m) { return 'डॉक्टर अपॉइंटमेंट (' + m[1] + ')'; },
      gu: function (m) { return 'ડૉક્ટર એપોઇન્ટમેન્ટ્સ (' + m[1] + ')'; }
    },
    {
      re: /^Lab Appointments\s*\((\d+)\)$/i,
      hi: function (m) { return 'लैब अपॉइंटमेंट (' + m[1] + ')'; },
      gu: function (m) { return 'લેબ એપોઇન્ટમેન્ટ્સ (' + m[1] + ')'; }
    },
    {
      re: /^Your Token:\s*#?(\d+)$/i,
      hi: function (m) { return 'आपका टोकन: #' + m[1]; },
      gu: function (m) { return 'તમારો ટોકન: #' + m[1]; }
    },
    {
      re: /^Running Token:\s*#?(\d+)$/i,
      hi: function (m) { return 'चल रहा टोकन: #' + m[1]; },
      gu: function (m) { return 'ચાલુ ટોકન: #' + m[1]; }
    },
    {
      re: /^Date:\s*(.+)$/i,
      hi: function (m) { return 'तिथि: ' + m[1]; },
      gu: function (m) { return 'તારીખ: ' + m[1]; }
    },
    {
      re: /^Reason:\s*(.+)$/i,
      hi: function (m) { return 'कारण: ' + m[1]; },
      gu: function (m) { return 'કારણ: ' + m[1]; }
    },
    {
      re: /^Hospital:\s*(.+)$/i,
      hi: function (m) { return 'अस्पताल: ' + m[1]; },
      gu: function (m) { return 'હોસ્પિટલ: ' + m[1]; }
    },
    {
      re: /^Email:\s*(.+)$/i,
      hi: function (m) { return 'ईमेल: ' + m[1]; },
      gu: function (m) { return 'ઇમેઇલ: ' + m[1]; }
    },
    {
      re: /^Phone:\s*(.+)$/i,
      hi: function (m) { return 'फ़ोन: ' + m[1]; },
      gu: function (m) { return 'ફોન: ' + m[1]; }
    },
    {
      re: /^Address:\s*(.+)$/i,
      hi: function (m) { return 'पता: ' + m[1]; },
      gu: function (m) { return 'સરનામું: ' + m[1]; }
    }
  ];

  // Build case-insensitive lookup table
  var LOWER_DICT = {};
  Object.keys(DICT).forEach(function (k) {
    LOWER_DICT[k.toLowerCase()] = DICT[k];
  });

  var textOriginals = new WeakMap();
  var attrOriginals = new WeakMap();
  var originalTitle = document.title;
  var observer = null;
  var applyTimer = null;

  function getStoredLang() {
    try {
      var urlParams = new URLSearchParams(window.location.search);
      var qLang = urlParams.get('lang');
      if (qLang && SUPPORTED.indexOf(qLang) !== -1) {
        localStorage.setItem(STORAGE_KEY, qLang);
        return qLang;
      }
      var saved = localStorage.getItem(STORAGE_KEY);
      if (saved && SUPPORTED.indexOf(saved) !== -1) return saved;
    } catch (e) {}
    return 'en';
  }

  function translateString(raw, lang) {
    if (!raw || lang === 'en') return raw;
    var lead = raw.match(/^\s*/)[0];
    var trail = raw.match(/\s*$/)[0];
    var trimmed = raw.trim();
    if (!trimmed) return raw;

    // Separate leading emoji/symbols from text if present
    var prefixMatch = trimmed.match(/^([^\p{L}\p{N}]+)\s+(.+)$/u);
    var symbolPrefix = '';
    var core = trimmed;
    if (prefixMatch && (DICT[prefixMatch[2]] || LOWER_DICT[prefixMatch[2].toLowerCase()])) {
      symbolPrefix = prefixMatch[1] + ' ';
      core = prefixMatch[2];
    }

    var entry = DICT[core] || LOWER_DICT[core.toLowerCase()];
    if (entry && entry[lang]) {
      return lead + symbolPrefix + entry[lang] + trail;
    }

    for (var i = 0; i < PATTERNS.length; i++) {
      var m = core.match(PATTERNS[i].re);
      if (m && PATTERNS[i][lang]) {
        return lead + symbolPrefix + PATTERNS[i][lang](m) + trail;
      }
    }

    return raw;
  }

  function shouldSkipNode(node) {
    var el = node.parentElement;
    if (!el) return true;
    var tag = el.tagName;
    if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'NOSCRIPT' || tag === 'TEXTAREA' || tag === 'CODE' || tag === 'PRE') {
      return true;
    }
    if (el.closest && el.closest('#chr-lang-switcher, [data-no-translate="1"]')) {
      return true;
    }
    return false;
  }

  function applyTranslation(lang) {
    if (!document.body) return;
    document.documentElement.lang = lang;

    // Document title
    var translatedTitle = translateString(originalTitle, lang);
    if (document.title !== translatedTitle) {
      document.title = translatedTitle;
    }

    // Walk text nodes
    var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null);
    var node;
    while ((node = walker.nextNode())) {
      if (shouldSkipNode(node)) continue;
      if (!textOriginals.has(node)) {
        textOriginals.set(node, node.nodeValue);
      }
      var orig = textOriginals.get(node);
      var nextVal = lang === 'en' ? orig : translateString(orig, lang);
      if (node.nodeValue !== nextVal) {
        node.nodeValue = nextVal;
      }
    }

    // Walk inputs/placeholders/titles
    var els = document.body.querySelectorAll('input[placeholder], textarea[placeholder], input[type="submit"], input[type="button"], [title]');
    for (var i = 0; i < els.length; i++) {
      var el = els[i];
      if (el.closest && el.closest('#chr-lang-switcher, [data-no-translate="1"]')) continue;

      if (!attrOriginals.has(el)) {
        attrOriginals.set(el, {
          placeholder: el.getAttribute('placeholder'),
          title: el.getAttribute('title'),
          value: (el.tagName === 'INPUT' && (el.type === 'submit' || el.type === 'button')) ? el.value : null
        });
      }
      var savedAttrs = attrOriginals.get(el);
      if (savedAttrs.placeholder !== null) {
        el.setAttribute('placeholder', lang === 'en' ? savedAttrs.placeholder : translateString(savedAttrs.placeholder, lang));
      }
      if (savedAttrs.title !== null) {
        el.setAttribute('title', lang === 'en' ? savedAttrs.title : translateString(savedAttrs.title, lang));
      }
      if (savedAttrs.value !== null) {
        el.value = lang === 'en' ? savedAttrs.value : translateString(savedAttrs.value, lang);
      }
    }

    updateSwitcherUI(lang);
  }

  function setLang(lang) {
    if (SUPPORTED.indexOf(lang) === -1) lang = 'en';
    try { localStorage.setItem(STORAGE_KEY, lang); } catch (e) {}

    // If on privacy_dpdp.php, keep server-side legal text in sync via ?lang=
    if (window.location.pathname.indexOf('privacy_dpdp.php') !== -1) {
      var u = new URL(window.location.href);
      if (u.searchParams.get('lang') !== lang) {
        u.searchParams.set('lang', lang);
        window.location.href = u.toString();
        return;
      }
    }

    applyTranslation(lang);
  }

  function updateSwitcherUI(activeLang) {
    var btns = document.querySelectorAll('#chr-lang-switcher button[data-lang]');
    for (var i = 0; i < btns.length; i++) {
      var isActive = btns[i].getAttribute('data-lang') === activeLang;
      btns[i].style.background = isActive ? '#0d9488' : 'transparent';
      btns[i].style.color = isActive ? '#ffffff' : '#1e3a46';
      btns[i].style.fontWeight = isActive ? '700' : '600';
    }
  }

  function createSwitcher() {
    if (document.getElementById('chr-lang-switcher') || !document.body) return;
    var wrap = document.createElement('div');
    wrap.id = 'chr-lang-switcher';
    wrap.setAttribute('data-no-translate', '1');
    wrap.setAttribute('aria-label', 'Language Selector');
    wrap.style.cssText = [
      'position:fixed',
      'left:14px',
      'bottom:14px',
      'z-index:9998',
      'display:inline-flex',
      'align-items:center',
      'gap:4px',
      'padding:4px 6px',
      'background:rgba(255,255,255,0.95)',
      'backdrop-filter:blur(12px)',
      '-webkit-backdrop-filter:blur(12px)',
      'border:1px solid rgba(13,148,136,0.28)',
      'border-radius:999px',
      'box-shadow:0 8px 24px rgba(15,37,48,0.16)',
      'font-family:system-ui,-apple-system,sans-serif',
      'font-size:12px'
    ].join(';');

    var icon = document.createElement('span');
    icon.textContent = '🌐';
    icon.style.cssText = 'padding:0 3px 0 4px;font-size:13px;';
    wrap.appendChild(icon);

    var langs = [
      { code: 'en', label: 'EN' },
      { code: 'hi', label: 'हिं' },
      { code: 'gu', label: 'ગુજ' }
    ];

    langs.forEach(function (item) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.setAttribute('data-lang', item.code);
      btn.textContent = item.label;
      btn.style.cssText = 'border:none;border-radius:999px;padding:4px 9px;cursor:pointer;font-size:11.5px;transition:all 0.15s ease;';
      btn.addEventListener('click', function () {
        setLang(item.code);
      });
      wrap.appendChild(btn);
    });

    document.body.appendChild(wrap);
  }

  function startObserver() {
    if (!window.MutationObserver || !document.body) return;
    observer = new MutationObserver(function () {
      var lang = getStoredLang();
      if (lang === 'en') return;
      clearTimeout(applyTimer);
      applyTimer = setTimeout(function () {
        applyTranslation(lang);
      }, 60);
    });
    observer.observe(document.body, { childList: true, subtree: true });
  }

  function maybeShowLoginLangPrompt() {
    if (!document.body) return;
    var params;
    var hasParam = false;
    try {
      params = new URLSearchParams(window.location.search);
      hasParam = params.get('lang_prompt') === '1';
    } catch (e) {}

    var alreadyPrompted = false;
    try {
      alreadyPrompted = !!localStorage.getItem(STORAGE_KEY) || localStorage.getItem('chr_lang_prompted') === '1';
    } catch (e) {}

    if (!hasParam && alreadyPrompted) return;

    // Clean ?lang_prompt=1 from URL without reloading
    if (hasParam) {
      try {
        params.delete('lang_prompt');
        var qs = params.toString();
        var cleanUrl = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
        window.history.replaceState({}, '', cleanUrl);
      } catch (e) {}
    }

    if (document.getElementById('chr-lang-login-popup')) return;

    var pop = document.createElement('div');
    pop.id = 'chr-lang-login-popup';
    pop.setAttribute('data-no-translate', '1');
    pop.style.cssText = [
      'position:fixed',
      'top:18px',
      'left:50%',
      'transform:translateX(-50%)',
      'z-index:10001',
      'width:min(360px, calc(100vw - 28px))',
      'background:rgba(255,255,255,0.98)',
      'backdrop-filter:blur(16px)',
      '-webkit-backdrop-filter:blur(16px)',
      'border:1.5px solid rgba(13,148,136,0.35)',
      'border-top:4px solid #0d9488',
      'border-radius:16px',
      'box-shadow:0 20px 45px rgba(15,37,48,0.24)',
      'padding:14px 16px',
      'font-family:system-ui,-apple-system,sans-serif',
      'color:#0f2530'
    ].join(';');

    var header = document.createElement('div');
    header.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;';

    var title = document.createElement('div');
    title.style.cssText = 'font-weight:800;font-size:14px;color:#143947;';
    title.textContent = '🌐 Select Your Language';

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.textContent = '✕';
    closeBtn.setAttribute('aria-label', 'Close');
    closeBtn.style.cssText = 'border:none;background:transparent;font-size:15px;cursor:pointer;color:#64748b;padding:2px 6px;';
    closeBtn.addEventListener('click', function () {
      try { localStorage.setItem('chr_lang_prompted', '1'); } catch (e) {}
      pop.remove();
    });

    header.appendChild(title);
    header.appendChild(closeBtn);
    pop.appendChild(header);

    var sub = document.createElement('div');
    sub.style.cssText = 'font-size:12px;color:#475569;margin-bottom:10px;line-height:1.4;';
    sub.textContent = 'Choose English, हिन्दी (Hindi), or ગુજરાતી (Gujarati):';
    pop.appendChild(sub);

    var btnRow = document.createElement('div');
    btnRow.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;';

    var choices = [
      { code: 'en', label: 'English' },
      { code: 'hi', label: 'हिन्दी (Hindi)' },
      { code: 'gu', label: 'ગુજરાતી (Gujarati)' }
    ];
    var current = getStoredLang();
    choices.forEach(function (c) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = c.label;
      var active = c.code === current;
      b.style.cssText = 'flex:1 1 auto;padding:8px 10px;border-radius:10px;cursor:pointer;font-size:12.5px;font-weight:700;border:1px solid ' + (active ? '#0d9488' : '#cbd5e1') + ';background:' + (active ? '#0d9488' : '#f8fafc') + ';color:' + (active ? '#ffffff' : '#0f2530') + ';';
      b.addEventListener('click', function () {
        try { localStorage.setItem('chr_lang_prompted', '1'); } catch (e) {}
        setLang(c.code);
        pop.remove();
      });
      btnRow.appendChild(b);
    });
    pop.appendChild(btnRow);

    document.body.appendChild(pop);
  }

  function init() {
    createSwitcher();
    var lang = getStoredLang();
    applyTranslation(lang);
    startObserver();
    maybeShowLoginLangPrompt();
  }

  window.chrSetLanguage = setLang;
  window.chrGetLanguage = getStoredLang;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
