/**
 * FreshSupply — i18n.js
 * English / Hindi / Telugu for the storefront.
 *
 * How it works: the pages stay in English. This file walks the page, and wherever a piece of
 * text (or a placeholder / aria-label / title / alt) matches an English line in the table below,
 * it shows the translation instead. A MutationObserver does the same for anything the shop
 * draws later (catalogue cards, cart rows, toasts). The English original is remembered, so
 * switching back to English restores it exactly. Anything not in the table stays English.
 *
 * To add a line: put the exact English text on the left, [Hindi, Telugu] on the right.
 * "{0}", "{1}" stand for a part that changes (a number, a name, a price) and is kept as is.
 */
(function () {
  'use strict';

  var KEY = 'fs_lang';
  var LANGS = { en: 'English', hi: 'हिन्दी', te: 'తెలుగు' };
  var SHORT = { en: 'EN', hi: 'HI', te: 'TE' };
  var IDX = { hi: 0, te: 1 };

  // ── Vegetable names: [Hindi, Telugu]. Matched on the full name, then on the name before "(" ──
  var VEG = {
    'tomato': ['टमाटर', 'టమాటా'],
    'potato': ['आलू', 'బంగాళదుంప'],
    'onion': ['प्याज़', 'ఉల్లిపాయ'],
    'brinjal': ['बैंगन', 'వంకాయ'],
    'eggplant': ['बैंगन', 'వంకాయ'],
    'cabbage': ['पत्ता गोभी', 'క్యాబేజీ'],
    'cauliflower': ['फूलगोभी', 'కాలీఫ్లవర్'],
    'spinach': ['पालक', 'పాలకూర'],
    'coriander': ['धनिया', 'కొత్తిమీర'],
    'green chilli': ['हरी मिर्च', 'పచ్చిమిర్చి'],
    'green chili': ['हरी मिर्च', 'పచ్చిమిర్చి'],
    'capsicum': ['शिमला मिर्च', 'క్యాప్సికమ్'],
    'carrot': ['गाजर', 'క్యారెట్'],
    'beans': ['बीन्स', 'బీన్స్'],
    'beans (french)': ['फ्रेंच बीन्स', 'ఫ్రెంచ్ బీన్స్'],
    'peas': ['मटर', 'బఠానీ'],
    'pumpkin': ['कद्दू', 'గుమ్మడికాయ'],
    'ladyfinger': ['भिंडी', 'బెండకాయ'],
    'okra': ['भिंडी', 'బెండకాయ'],
    'cucumber': ['खीरा', 'దోసకాయ'],
    'raddish': ['मूली', 'ముల్లంగి'],
    'radish': ['मूली', 'ముల్లంగి'],
    'sweet potato': ['शकरकंद', 'చిలగడదుంప'],
    'ginger': ['अदरक', 'అల్లం'],
    'garlic': ['लहसुन', 'వెల్లుల్లి'],
    'lemon': ['नींबू', 'నిమ్మకాయ'],
    'mint': ['पुदीना', 'పుదీనా'],
    'bottle gourd': ['लौकी', 'సొరకాయ'],
    'bitter gourd': ['करेला', 'కాకరకాయ'],
    'ridge gourd': ['तोरई', 'బీరకాయ'],
    'drumstick': ['सहजन', 'మునగకాయ'],
    'beetroot': ['चुकंदर', 'బీట్‌రూట్'],
    'curry leaves': ['कड़ी पत्ता', 'కరివేపాకు'],
    'raw banana': ['कच्चा केला', 'అరటికాయ'],
    'banana': ['केला', 'అరటిపండు'],
    'coconut': ['नारियल', 'కొబ్బరి'],
    'fenugreek': ['मेथी', 'మెంతికూర'],
    'methi': ['मेथी', 'మెంతికూర'],
    'cluster beans': ['ग्वार फली', 'గోరుచిక్కుడు'],
    'broccoli': ['ब्रोकली', 'బ్రోకలీ'],
    'mushroom': ['मशरूम', 'పుట్టగొడుగులు'],
    'corn': ['मक्का', 'మొక్కజొన్న'],
    'sweet corn': ['स्वीट कॉर्न', 'స్వీట్ కార్న్'],
    'baby corn': ['बेबी कॉर्न', 'బేబీ కార్న్'],
    'yam': ['जिमीकंद', 'కంద'],
    'spring onion': ['हरा प्याज़', 'ఉల్లికాడలు'],
    'lettuce': ['सलाद पत्ता', 'లెట్యూస్'],
    'tamarind': ['इमली', 'చింతపండు'],
    'apple': ['सेब', 'ఆపిల్'],
    'mango': ['आम', 'మామిడి'],
    'papaya': ['पपीता', 'బొప్పాయి'],
    'watermelon': ['तरबूज़', 'పుచ్చకాయ'],
    'orange': ['संतरा', 'నారింజ']
  };

  // ── Interface text: 'English': [Hindi, Telugu] ──
  var UI = {
    // header, navigation, footer
    'Skip to main content': ['मुख्य सामग्री पर जाएँ', 'ప్రధాన కంటెంట్‌కు వెళ్లండి'],
    'Search vegetables…': ['सब्ज़ियाँ खोजें…', 'కూరగాయలు వెతకండి…'],
    'Search vegetables': ['सब्ज़ियाँ खोजें', 'కూరగాయలు వెతకండి'],
    'Login / Sign Up': ['लॉगिन / साइन अप', 'లాగిన్ / సైన్ అప్'],
    'Login or Sign Up': ['लॉगिन या साइन अप', 'లాగిన్ లేదా సైన్ అప్'],
    'Shopping Cart': ['कार्ट', 'కార్ట్'],
    'Order': ['ऑर्डर', 'ఆర్డర్'],
    'Cart': ['कार्ट', 'కార్ట్'],
    'Account': ['खाता', 'ఖాతా'],
    'Account, help and policies': ['खाता, सहायता और नीतियाँ', 'ఖాతా, సహాయం మరియు విధానాలు'],
    'Order vegetables': ['सब्ज़ियाँ ऑर्डर करें', 'కూరగాయలు ఆర్డర్ చేయండి'],
    'View cart': ['कार्ट देखें', 'కార్ట్ చూడండి'],
    'Back to top of page': ['ऊपर जाएँ', 'పైకి వెళ్లండి'],
    'Contact us': ['संपर्क करें', 'మమ్మల్ని సంప్రదించండి'],
    'Call': ['कॉल करें', 'కాల్ చేయండి'],
    'Call us': ['कॉल करें', 'కాల్ చేయండి'],
    'WhatsApp': ['व्हाट्सऐप', 'వాట్సాప్'],
    'Chat with us': ['हमसे चैट करें', 'మాతో చాట్ చేయండి'],
    'Chat on WhatsApp': ['व्हाट्सऐप पर चैट करें', 'వాట్సాప్‌లో చాట్ చేయండి'],
    'Call supplier at {0}': ['{0} पर सप्लायर को कॉल करें', '{0} కు సప్లయర్‌కు కాల్ చేయండి'],
    'Language': ['भाषा', 'భాష'],
    'Choose language': ['भाषा चुनें', 'భాషను ఎంచుకోండి'],
    'My Account - orders, profile, and saved addresses': ['मेरा खाता: ऑर्डर, प्रोफ़ाइल और सहेजे पते', 'నా ఖాతా: ఆర్డర్లు, ప్రొఫైల్ మరియు సేవ్ చేసిన చిరునామాలు'],
    'Logout': ['लॉगआउट', 'లాగౌట్'],
    'Logout?': ['लॉगआउट करें?', 'లాగౌట్ చేయాలా?'],
    'Stay Logged In': ['लॉग इन रहें', 'లాగిన్‌లోనే ఉండండి'],
    'Yes, Logout': ['हाँ, लॉगआउट करें', 'అవును, లాగౌట్'],
    'Logging out…': ['लॉगआउट हो रहा है…', 'లాగౌట్ అవుతోంది…'],
    'Policies and help': ['नीतियाँ और सहायता', 'విధానాలు మరియు సహాయం'],
    'About': ['हमारे बारे में', 'మా గురించి'],
    'FAQ': ['अक्सर पूछे जाने वाले प्रश्न', 'తరచుగా అడిగే ప్రశ్నలు'],
    'Contact': ['संपर्क', 'సంప్రదించండి'],
    'Privacy Policy': ['गोपनीयता नीति', 'గోప్యతా విధానం'],
    'Terms and Conditions': ['नियम और शर्तें', 'నిబంధనలు మరియు షరతులు'],
    'Refund and Cancellation': ['रिफंड और रद्दीकरण', 'రీఫండ్ మరియు రద్దు'],
    'FreshSupply. Wholesale vegetables for hotels, restaurants and households.': [
      'FreshSupply. होटलों, रेस्टोरेंट और घरों के लिए थोक सब्ज़ियाँ।',
      'FreshSupply. హోటళ్లు, రెస్టారెంట్లు మరియు ఇళ్ల కోసం హోల్‌సేల్ కూరగాయలు.'],

    // install bar
    'Get the FreshSupply app': ['FreshSupply ऐप पाएँ', 'FreshSupply యాప్ పొందండి'],
    'Open it from your home screen': ['इसे होम स्क्रीन से खोलें', 'హోమ్ స్క్రీన్ నుండి తెరవండి'],
    'Install': ['इंस्टॉल करें', 'ఇన్‌స్టాల్ చేయండి'],
    'Install app': ['ऐप इंस्टॉल करें', 'యాప్ ఇన్‌స్టాల్ చేయండి'],
    'Close install offer': ['बंद करें', 'మూసివేయండి'],
    'Tap Share, then Add to Home Screen': ['शेयर दबाएँ, फिर “होम स्क्रीन में जोड़ें” चुनें', 'షేర్ నొక్కి, “హోమ్ స్క్రీన్‌కు జోడించు” ఎంచుకోండి'],
    'Tap the ⋮ menu, then Add to Home screen': ['⋮ मेन्यू दबाएँ, फिर “होम स्क्रीन पर जोड़ें” चुनें', '⋮ మెనూ నొక్కి, “హోమ్ స్క్రీన్‌కు జోడించు” ఎంచుకోండి'],

    // home: hero and catalogue
    'Fresh vegetables, delivered tomorrow': ['ताज़ी सब्ज़ियाँ, कल आपके द्वार', 'తాజా కూరగాయలు, రేపే మీ ఇంటికి'],
    'Free delivery on orders above {0}': ['{0} से ऊपर के ऑर्डर पर मुफ़्त डिलीवरी', '{0} పైబడిన ఆర్డర్లపై ఉచిత డెలివరీ'],
    'Min. order {0} · Delivery {1}, free above {2}': ['न्यूनतम ऑर्डर {0} · डिलीवरी {1}, {2} से ऊपर मुफ़्त', 'కనీస ఆర్డర్ {0} · డెలివరీ {1}, {2} పైన ఉచితం'],
    '{0} delivery · add {1} more for free': ['{0} डिलीवरी · मुफ़्त के लिए {1} और जोड़ें', '{0} డెలివరీ · ఉచితానికి {1} ఇంకా జోడించండి'],
    'Free delivery unlocked': ['मुफ़्त डिलीवरी मिल गई', 'ఉచిత డెలివరీ వచ్చింది'],
    'Free delivery': ['मुफ़्त डिलीवरी', 'ఉచిత డెలివరీ'],
    'Vegetables': ['सब्ज़ियाँ', 'కూరగాయలు'],
    "Today's prices": ['आज के भाव', 'నేటి ధరలు'],
    "Today's Order": ['आज का ऑर्डर', 'నేటి ఆర్డర్'],
    'Refresh Prices': ['भाव अपडेट करें', 'ధరలు రిఫ్రెష్ చేయండి'],
    'Refresh vegetable prices': ['सब्ज़ियों के भाव अपडेट करें', 'కూరగాయల ధరలు రిఫ్రెష్ చేయండి'],
    'Prices updated!': ['भाव अपडेट हो गए!', 'ధరలు అప్‌డేట్ అయ్యాయి!'],
    'Loading catalogue…': ['सूची लोड हो रही है…', 'జాబితా లోడ్ అవుతోంది…'],
    'No vegetables available': ['कोई सब्ज़ी उपलब्ध नहीं', 'కూరగాయలు అందుబాటులో లేవు'],
    'Please try again in a moment.': ['कृपया थोड़ी देर में फिर कोशिश करें।', 'దయచేసి కొద్దిసేపటి తర్వాత మళ్లీ ప్రయత్నించండి.'],
    'No results for "{0}"': ['"{0}" के लिए कोई परिणाम नहीं', '"{0}" కోసం ఫలితాలు లేవు'],
    'Try a different search term': ['कोई दूसरा शब्द खोजकर देखें', 'వేరే పదంతో వెతికి చూడండి'],
    'Unavailable': ['उपलब्ध नहीं', 'అందుబాటులో లేదు'],
    '/ pc': ['/ नग', '/ ముక్క'],
    '/ bunch': ['/ गुच्छा', '/ కట్ట'],
    '/ dozen': ['/ दर्जन', '/ డజను'],
    '/ kg': ['/ किलो', '/ కిలో'],
    'Add {0} to cart': ['{0} कार्ट में जोड़ें', '{0}ను కార్ట్‌కు జోడించండి'],
    'Add one more {0}': ['{0} एक और जोड़ें', '{0} మరొకటి జోడించండి'],
    'Remove {0} from cart': ['{0} कार्ट से हटाएँ', '{0}ను కార్ట్ నుండి తొలగించండి'],
    'Decrease quantity of {0}': ['{0} की मात्रा घटाएँ', '{0} పరిమాణం తగ్గించండి'],
    'Quantity of {0}': ['{0} की मात्रा', '{0} పరిమాణం'],
    'Choose quantity of {0}': ['{0} की मात्रा चुनें', '{0} పరిమాణం ఎంచుకోండి'],
    'Maximum {0} {1} of {2} per order. Please call us for more.': ['एक ऑर्डर में {2} अधिकतम {0} {1}। ज़्यादा के लिए कृपया हमें कॉल करें।', 'ఒక ఆర్డర్‌లో {2} గరిష్టంగా {0} {1}. ఎక్కువ కావాలంటే దయచేసి కాల్ చేయండి.'],
    'Order Summary': ['ऑर्डर सारांश', 'ఆర్డర్ సారాంశం'],
    '{0} items': ['{0} आइटम', '{0} వస్తువులు'],
    '{0} Items': ['{0} आइटम', '{0} వస్తువులు'],
    '{0} item': ['{0} आइटम', '{0} వస్తువు'],
    '{0} Item': ['{0} आइटम', '{0} వస్తువు'],
    'No items yet': ['अभी कोई आइटम नहीं', 'ఇంకా వస్తువులు లేవు'],
    'Add vegetables from the list': ['सूची से सब्ज़ियाँ जोड़ें', 'జాబితా నుండి కూరగాయలు జోడించండి'],
    'Subtotal': ['उप-कुल', 'ఉప మొత్తం'],
    'Transport': ['परिवहन', 'రవాణా'],
    'Total': ['कुल', 'మొత్తం'],
    'Proceed to Order': ['ऑर्डर आगे बढ़ाएँ', 'ఆర్డర్‌కు కొనసాగండి'],
    'Clear all items': ['सभी आइटम हटाएँ', 'అన్ని వస్తువులను తొలగించండి'],
    'Thank you. Your message has been received.': ['धन्यवाद। आपका संदेश हमें मिल गया है।', 'ధన్యవాదాలు. మీ సందేశం మాకు అందింది.'],
    'Please fill in Name, Email, and Message.': ['कृपया नाम, ईमेल और संदेश भरें।', 'దయచేసి పేరు, ఇమెయిల్ మరియు సందేశం నింపండి.'],
    'Could not submit feedback. Please try again or contact us directly.': ['संदेश नहीं भेजा जा सका। कृपया फिर कोशिश करें या सीधे हमसे संपर्क करें।', 'సందేశం పంపలేకపోయాం. దయచేసి మళ్లీ ప్రయత్నించండి లేదా నేరుగా మమ్మల్ని సంప్రదించండి.'],
    'Send message': ['संदेश भेजें', 'సందేశం పంపండి'],
    'Sending…': ['भेज रहे हैं…', 'పంపుతున్నాం…'],
    'Download invoice': ['इनवॉइस डाउनलोड करें', 'ఇన్‌వాయిస్ డౌన్‌లోడ్ చేయండి'],
    'Download invoice (PDF)': ['इनवॉइस डाउनलोड करें (PDF)', 'ఇన్‌వాయిస్ డౌన్‌లోడ్ చేయండి (PDF)'],
    'Appearance': ['दिखावट', 'రూపం'],
    'Match my phone': ['फ़ोन के अनुसार', 'ఫోన్‌కు అనుగుణంగా'],
    'Light': ['लाइट', 'లైట్'],
    'Dark': ['डार्क', 'డార్క్'],
    'Add {0} more for free delivery': ['मुफ़्त डिलीवरी के लिए {0} और जोड़ें', 'ఉచిత డెలివరీ కోసం {0} ఇంకా జోడించండి'],
    'Add {0} to order': ['ऑर्डर के लिए {0} और जोड़ें', 'ఆర్డర్ కోసం {0} ఇంకా జోడించండి'],
    '+ {0} delivery': ['+ {0} डिलीवरी', '+ {0} డెలివరీ'],
    'We are currently closed. You can add items and place the order when we open.': ['हम अभी बंद हैं। आप आइटम जोड़ सकते हैं और खुलने पर ऑर्डर दे सकते हैं।', 'మేము ప్రస్తుతం మూసివేసి ఉన్నాము. వస్తువులు జోడించవచ్చు, తెరిచాక ఆర్డర్ చేయవచ్చు.'],

    'Offer': ['ऑफ़र', 'ఆఫర్'],
    'Refunded': ['वापस किया गया', 'తిరిగి ఇచ్చారు'],
    'Credit note': ['क्रेडिट नोट', 'క్రెడిట్ నోట్'],
    'Ends tonight': ['आज रात खत्म', 'ఈ రాత్రితో ముగుస్తుంది'],
    'Ends tomorrow': ['कल खत्म', 'రేపు ముగుస్తుంది'],
    'Ends in {0} days': ['{0} दिन में खत्म', '{0} రోజుల్లో ముగుస్తుంది'],
    'Until {0}': ['{0} तक', '{0} వరకు'],
    'Save {0}%': ['{0}% बचाएँ', '{0}% ఆదా చేయండి'],
    'Was': ['पहले', 'ముందు'],
    'Shop': ['दुकान', 'షాప్'],
    'My orders': ['मेरे ऑर्डर', 'నా ఆర్డర్లు'],
    'Send a test notification': ['टेस्ट नोटिफ़िकेशन भेजें', 'టెస్ట్ నోటిఫికేషన్ పంపండి'],
    'Track order': ['ऑर्डर ट्रैक करें', 'ఆర్డర్ ట్రాక్ చేయండి'],
    'Help': ['मदद', 'సహాయం'],
    'Orders': ['ऑर्डर', 'ఆర్డర్లు'],
    'Offers today': ['आज के ऑफ़र', 'ఈరోజు ఆఫర్లు'],
    'Live offers and their last day.': ['चल रहे ऑफ़र और उनकी आखिरी तारीख।', 'ప్రస్తుత ఆఫర్లు, వాటి చివరి రోజు.'],
    'There are no offers right now. Check back soon.': ['अभी कोई ऑफ़र नहीं है। जल्द ही फिर देखें।', 'ప్రస్తుతం ఆఫర్లు లేవు. త్వరలో మళ్లీ చూడండి.'],
    'Order from the shop': ['दुकान से ऑर्डर करें', 'షాప్ నుండి ఆర్డర్ చేయండి'],
    'Know when your order is on its way': ['जानें कि आपका ऑर्डर कब निकला', 'మీ ఆర్డర్ ఎప్పుడు బయలుదేరిందో తెలుసుకోండి'],
    'Get order updates, offers and announcements.': ['ऑर्डर अपडेट, ऑफ़र और घोषणाएँ पाएँ।', 'ఆర్డర్ అప్‌డేట్లు, ఆఫర్లు, ప్రకటనలు పొందండి.'],
    'Turn on': ['चालू करें', 'ఆన్ చేయండి'],
    'Not now': ['अभी नहीं', 'ఇప్పుడు కాదు'],
    'Notifications': ['सूचनाएँ', 'నోటిఫికేషన్లు'],
    'Order updates, offers and announcements': ['ऑर्डर अपडेट, ऑफ़र और घोषणाएँ', 'ఆర్డర్ అప్‌డేట్లు, ఆఫర్లు, ప్రకటనలు'],
    'On': ['चालू', 'ఆన్'],
    'Off': ['बंद', 'ఆఫ్'],
    'Notifications are on.': ['सूचनाएँ चालू हैं।', 'నోటిఫికేషన్లు ఆన్ అయ్యాయి.'],
    'Notifications are off.': ['सूचनाएँ बंद हैं।', 'నోటిఫికేషన్లు ఆఫ్ అయ్యాయి.'],
    'Blocked in browser settings': ['ब्राउज़र सेटिंग में बंद', 'బ్రౌజర్ సెట్టింగ్స్‌లో బ్లాక్ చేయబడింది'],
    "Today's offer": ['आज का ऑफ़र', 'ఈరోజు ఆఫర్'],
    'Add': ['जोड़ें', 'జోడించండి'],
    'Added': ['जुड़ गया', 'జోడించబడింది'],
    'Close offers': ['ऑफ़र बंद करें', 'ఆఫర్లను మూసివేయండి'],
    'Skip the market rush': ['बाज़ार की भीड़ से बचें', 'మార్కెట్ రద్దీని తప్పించుకోండి'],
    'Try again': ['फिर कोशिश करें', 'మళ్లీ ప్రయత్నించండి'],
    'Couldn\'t load the vegetables': ['सब्जियाँ लोड नहीं हो सकीं', 'కూరగాయలు లోడ్ కాలేదు'],
    'Check your internet connection and try again.': ['अपना इंटरनेट कनेक्शन जाँचें और फिर कोशिश करें।', 'మీ ఇంటర్నెట్ కనెక్షన్ తనిఖీ చేసి మళ్లీ ప్రయత్నించండి.'],
    'No vegetables match this filter': ['इस फ़िल्टर से कोई सब्जी नहीं मिली', 'ఈ ఫిల్టర్‌కు సరిపోయే కూరగాయలు లేవు'],
    'Clear filter': ['फ़िल्टर हटाएँ', 'ఫిల్టర్ తొలగించండి'],
    'Clear': ['हटाएँ', 'తొలగించండి'],
    'Could not update prices. Check your internet connection.': ['कीमतें अपडेट नहीं हो सकीं। इंटरनेट कनेक्शन जाँचें।', 'ధరలు అప్‌డేట్ కాలేదు. ఇంటర్నెట్ కనెక్షన్ తనిఖీ చేయండి.'],
    'Sort': ['क्रमबद्ध करें', 'క్రమం'],
    'Sort by': ['इसके अनुसार क्रमबद्ध करें', 'ఇలా క్రమబద్ధీకరించండి'],
    'Show': ['दिखाएँ', 'చూపించు'],
    'Recommended': ['सुझाए गए', 'సిఫార్సు చేసినవి'],
    'Price: low to high': ['कीमत: कम से ज़्यादा', 'ధర: తక్కువ నుండి ఎక్కువ'],
    'Price: high to low': ['कीमत: ज़्यादा से कम', 'ధర: ఎక్కువ నుండి తక్కువ'],
    'A to Z': ['A से Z', 'A నుండి Z'],
    'All': ['सभी', 'అన్నీ'],
    'Sold by kg': ['किलो के हिसाब से', 'కిలోల చొప్పున'],
    'Pieces & bunches': ['पीस और गुच्छे', 'ముక్కలు & కట్టలు'],
    'In my cart': ['मेरे कार्ट में', 'నా కార్ట్‌లో'],
    'Already in your cart': ['पहले से आपके कार्ट में है', 'ఇప్పటికే మీ కార్ట్‌లో ఉంది'],
    'Prices are still loading, try again in a moment.': ['कीमतें अभी लोड हो रही हैं, थोड़ी देर में फिर कोशिश करें।', 'ధరలు ఇంకా లోడ్ అవుతున్నాయి, కాసేపటి తర్వాత ప్రయత్నించండి.'],
    'Sold per piece': ['प्रति पीस', 'ముక్కకు'],
    'Sold per bunch': ['प्रति गुच्छा', 'కట్టకు'],
    'Sold per dozen': ['प्रति दर्जन', 'డజనుకు'],
    'You are offline. You can look around, but ordering needs internet.': ['आप ऑफ़लाइन हैं। आप देख सकते हैं, पर ऑर्डर के लिए इंटरनेट चाहिए।', 'మీరు ఆఫ్‌లైన్‌లో ఉన్నారు. చూడవచ్చు, కానీ ఆర్డర్ చేయడానికి ఇంటర్నెట్ కావాలి.'],
    'Back online': ['वापस ऑनलाइन', 'తిరిగి ఆన్‌లైన్‌లో'],
    'Offers': ['ऑफ़र', 'ఆఫర్లు'],

    // cart and checkout
    'Your cart': ['आपका कार्ट', 'మీ కార్ట్'],
    'Your cart is empty': ['आपका कार्ट खाली है', 'మీ కార్ట్ ఖాళీగా ఉంది'],
    'Your cart is empty.': ['आपका कार्ट खाली है।', 'మీ కార్ట్ ఖాళీగా ఉంది.'],
    'Add vegetables from the order page.': ['ऑर्डर पेज से सब्ज़ियाँ जोड़ें।', 'ఆర్డర్ పేజీ నుండి కూరగాయలు జోడించండి.'],
    'Start Ordering': ['ऑर्डर शुरू करें', 'ఆర్డర్ ప్రారంభించండి'],
    'Back to vegetables': ['सब्ज़ियों पर वापस', 'కూరగాయలకు తిరిగి'],
    'Add more vegetables': ['और सब्ज़ियाँ जोड़ें', 'మరిన్ని కూరగాయలు జోడించండి'],
    'Add More Items': ['और आइटम जोड़ें', 'మరిన్ని వస్తువులు జోడించండి'],
    'Items in your cart': ['आपके कार्ट के आइटम', 'మీ కార్ట్‌లోని వస్తువులు'],
    'Items': ['आइटम', 'వస్తువులు'],
    'Clear all': ['सब हटाएँ', 'అన్నీ తొలగించండి'],
    'Clear all items?': ['सभी आइटम हटाएँ?', 'అన్ని వస్తువులను తొలగించాలా?'],
    'All vegetables will be removed from your cart.': ['आपके कार्ट से सभी सब्ज़ियाँ हट जाएँगी।', 'మీ కార్ట్ నుండి అన్ని కూరగాయలు తొలగించబడతాయి.'],
    'Yes, Clear All': ['हाँ, सब हटाएँ', 'అవును, అన్నీ తొలగించండి'],
    'Cancel': ['रद्द करें', 'రద్దు చేయండి'],
    'OK': ['ठीक है', 'సరే'],
    'Yes': ['हाँ', 'అవును'],
    'Bill details': ['बिल का विवरण', 'బిల్లు వివరాలు'],
    'Item total': ['आइटम का कुल', 'వస్తువుల మొత్తం'],
    'Delivery': ['डिलीवरी', 'డెలివరీ'],
    'Delivery fee': ['डिलीवरी शुल्क', 'డెలివరీ ఛార్జీ'],
    'Free': ['मुफ़्त', 'ఉచితం'],
    'Total payable': ['कुल देय', 'చెల్లించాల్సిన మొత్తం'],
    'Total Payable': ['कुल देय', 'చెల్లించాల్సిన మొత్తం'],
    'Shortfall': ['कमी', 'తక్కువ'],
    'Minimum Order Not Met': ['न्यूनतम ऑर्डर पूरा नहीं हुआ', 'కనీస ఆర్డర్ చేరలేదు'],
    'Delivery address': ['डिलीवरी का पता', 'డెలివరీ చిరునామా'],
    'Delivery address *': ['डिलीवरी का पता *', 'డెలివరీ చిరునామా *'],
    'Delivery time': ['डिलीवरी का समय', 'డెలివరీ సమయం'],
    'Tomorrow delivery': ['कल की डिलीवरी', 'రేపటి డెలివరీ'],
    'Next day': ['अगले दिन', 'మరుసటి రోజు'],
    'Same day': ['उसी दिन', 'అదే రోజు'],
    'Coming soon': ['जल्द आ रहा है', 'త్వరలో వస్తుంది'],
    'Payment': ['भुगतान', 'చెల్లింపు'],
    'Payment method': ['भुगतान का तरीका', 'చెల్లింపు విధానం'],
    'Cash on Delivery': ['डिलीवरी पर नकद', 'డెలివరీపై నగదు'],
    'Cash on delivery': ['डिलीवरी पर नकद', 'డెలివరీపై నగదు'],
    'Cash on delivery (COD)': ['डिलीवरी पर नकद (COD)', 'డెలివరీపై నగదు (COD)'],
    'Cash or UPI on delivery': ['डिलीवरी पर नकद या UPI', 'డెలివరీపై నగదు లేదా UPI'],
    'Pay the delivery person when your order arrives': ['ऑर्डर पहुँचने पर डिलीवरी करने वाले को भुगतान करें', 'ఆర్డర్ వచ్చినప్పుడు డెలివరీ వ్యక్తికి చెల్లించండి'],
    'Please keep {0} ready for delivery. Pay in cash or by UPI.': ['डिलीवरी के समय {0} तैयार रखें। नकद या UPI से भुगतान करें।', 'డెలివరీ సమయంలో {0} సిద్ధంగా ఉంచండి. నగదు లేదా UPI ద్వారా చెల్లించండి.'],
    'Pay in cash or by UPI when they arrive.': ['पहुँचने पर नकद या UPI से भुगतान करें।', 'వచ్చినప్పుడు నగదు లేదా UPI ద్వారా చెల్లించండి.'],
    'Pay when delivered': ['डिलीवरी पर भुगतान करें', 'డెలివరీ అయ్యాక చెల్లించండి'],
    'Card, UPI or net banking': ['कार्ड, UPI या नेट बैंकिंग', 'కార్డ్, UPI లేదా నెట్ బ్యాంకింగ్'],
    'Special instructions': ['विशेष निर्देश', 'ప్రత్యేక సూచనలు'],
    'Add a note for delivery': ['डिलीवरी के लिए नोट जोड़ें', 'డెలివరీ కోసం నోట్ జోడించండి'],
    'e.g. deliver before 8 AM, call at the gate': ['जैसे: सुबह 8 बजे से पहले डिलीवर करें, गेट पर कॉल करें', 'ఉదా: ఉదయం 8 లోపు డెలివరీ చేయండి, గేటు వద్ద కాల్ చేయండి'],
    'Optional': ['वैकल्पिक', 'ఐచ్ఛికం'],
    'Place Order': ['ऑर्डर दें', 'ఆర్డర్ చేయండి'],
    'Place New Order': ['नया ऑर्डर दें', 'కొత్త ఆర్డర్ చేయండి'],
    'Place this order?': ['यह ऑर्डर दें?', 'ఈ ఆర్డర్ చేయాలా?'],
    'Confirm & Place Order': ['पुष्टि करें और ऑर्डर दें', 'నిర్ధారించి ఆర్డర్ చేయండి'],
    'Review Again': ['फिर से देखें', 'మళ్లీ సమీక్షించండి'],
    'Review your order before submitting. This action cannot be undone.': ['भेजने से पहले अपना ऑर्डर देख लें। इसे वापस नहीं किया जा सकता।', 'సమర్పించే ముందు మీ ఆర్డర్‌ను సరిచూసుకోండి. దీన్ని వెనక్కి తీసుకోలేరు.'],
    'Order placed': ['ऑर्डर हो गया', 'ఆర్డర్ చేయబడింది'],
    'Your order has been sent to the supplier.': ['आपका ऑर्डर सप्लायर को भेज दिया गया है।', 'మీ ఆర్డర్ సప్లయర్‌కు పంపబడింది.'],
    'Need help with your order?': ['ऑर्डर में मदद चाहिए?', 'మీ ఆర్డర్‌కు సహాయం కావాలా?'],
    'WhatsApp us': ['हमें व्हाट्सऐप करें', 'మాకు వాట్సాప్ చేయండి'],
    'Want to track your orders?': ['अपने ऑर्डर ट्रैक करना चाहते हैं?', 'మీ ఆర్డర్లను ట్రాక్ చేయాలనుకుంటున్నారా?'],
    'Create a free account': ['मुफ़्त खाता बनाएँ', 'ఉచిత ఖాతా సృష్టించండి'],
    'Order before cutoff': ['कटऑफ़ से पहले ऑर्डर करें', 'కటాఫ్ ముందు ఆర్డర్ చేయండి'],
    'Store Closed': ['दुकान बंद है', 'దుకాణం మూసివేయబడింది'],
    'Network Error': ['नेटवर्क त्रुटि', 'నెట్‌వర్క్ లోపం'],
    'Network error. Please try again.': ['नेटवर्क त्रुटि। कृपया फिर कोशिश करें।', 'నెట్‌వర్క్ లోపం. దయచేసి మళ్లీ ప్రయత్నించండి.'],
    'Something went wrong. Your cart has been preserved.': ['कुछ गड़बड़ हुई। आपका कार्ट सुरक्षित है।', 'ఏదో తప్పు జరిగింది. మీ కార్ట్ భద్రంగా ఉంది.'],
    'Order Failed': ['ऑर्डर नहीं हो सका', 'ఆర్డర్ విఫలమైంది'],
    'Order could not be placed. Please try again.': ['ऑर्डर नहीं दिया जा सका। कृपया फिर कोशिश करें।', 'ఆర్డర్ చేయలేకపోయాము. దయచేసి మళ్లీ ప్రయత్నించండి.'],
    'Payment cancelled.': ['भुगतान रद्द हो गया।', 'చెల్లింపు రద్దయింది.'],

    'Add {0} more (min. {1} order)': ['{0} और जोड़ें (न्यूनतम ऑर्डर {1})', '{0} ఇంకా జోడించండి (కనీస ఆర్డర్ {1})'],
    'Add {0} more': ['{0} और जोड़ें', '{0} ఇంకా జోడించండి'],
    'Add {0} more for': ['{0} और जोड़ने पर', '{0} ఇంకా జోడిస్తే'],
    'free delivery': ['मुफ़्त डिलीवरी', 'ఉచిత డెలివరీ'],
    'You get': ['आपको इस ऑर्डर पर', 'ఈ ఆర్డర్‌పై మీకు'],
    'on this order': ['मिलेगी', 'లభిస్తుంది'],
    'incl. {0} delivery': ['{0} डिलीवरी सहित', '{0} డెలివరీతో సహా'],
    'Today, order by {0}': ['आज ही ऑर्डर करें, {0} तक', 'ఈరోజే ఆర్డర్ చేయండి, {0} లోపు'],
    'Cutoff at {0} passed': ['{0} की कटऑफ़ निकल चुकी है', '{0} కటాఫ్ దాటిపోయింది'],

    // addresses and location
    'Saved addresses': ['सहेजे गए पते', 'సేవ్ చేసిన చిరునామాలు'],
    'New Address': ['नया पता', 'కొత్త చిరునామా'],
    'New address': ['नया पता', 'కొత్త చిరునామా'],
    'Enter new address': ['नया पता दर्ज करें', 'కొత్త చిరునామా నమోదు చేయండి'],
    'Edit address': ['पता बदलें', 'చిరునామా మార్చండి'],
    'Save Address': ['पता सहेजें', 'చిరునామా సేవ్ చేయండి'],
    'Update Address': ['पता अपडेट करें', 'చిరునామా అప్‌డేట్ చేయండి'],
    'Set as default address': ['डिफ़ॉल्ट पता बनाएँ', 'డిఫాల్ట్ చిరునామాగా సెట్ చేయండి'],
    'Use my current location': ['मेरी मौजूदा लोकेशन इस्तेमाल करें', 'నా ప్రస్తుత లొకేషన్ ఉపయోగించండి'],
    'Current location': ['मौजूदा लोकेशन', 'ప్రస్తుత లొకేషన్'],
    'Update location': ['लोकेशन अपडेट करें', 'లొకేషన్ అప్‌డేట్ చేయండి'],
    'Location pinned': ['लोकेशन पिन हो गई', 'లొకేషన్ పిన్ చేయబడింది'],
    'Remove pin': ['पिन हटाएँ', 'పిన్ తొలగించండి'],
    'Label': ['नाम', 'లేబుల్'],
    'Home': ['घर', 'ఇల్లు'],
    'Office': ['ऑफ़िस', 'ఆఫీస్'],
    'Other': ['अन्य', 'ఇతర'],
    'Full Name *': ['पूरा नाम *', 'పూర్తి పేరు *'],
    'Full name *': ['पूरा नाम *', 'పూర్తి పేరు *'],
    'Phone': ['फ़ोन', 'ఫోన్'],
    'Phone number *': ['फ़ोन नंबर *', 'ఫోన్ నంబర్ *'],
    'Address Line 1 *': ['पता पंक्ति 1 *', 'చిరునామా లైన్ 1 *'],
    'Address Line 2': ['पता पंक्ति 2', 'చిరునామా లైన్ 2'],
    'City / Town *': ['शहर / कस्बा *', 'నగరం / పట్టణం *'],
    'State *': ['राज्य *', 'రాష్ట్రం *'],
    'Select State': ['राज्य चुनें', 'రాష్ట్రాన్ని ఎంచుకోండి'],
    'PIN Code *': ['पिन कोड *', 'పిన్ కోడ్ *'],
    'Your full name': ['आपका पूरा नाम', 'మీ పూర్తి పేరు'],
    '10-digit mobile number': ['10 अंकों का मोबाइल नंबर', '10 అంకెల మొబైల్ నంబర్'],
    '6-digit pincode': ['6 अंकों का पिनकोड', '6 అంకెల పిన్‌కోడ్'],
    'House / flat no., street, area, near landmark, city, PIN': ['मकान / फ़्लैट नं., गली, इलाका, लैंडमार्क के पास, शहर, पिन', 'ఇంటి / ఫ్లాట్ నం., వీధి, ప్రాంతం, ల్యాండ్‌మార్క్ దగ్గర, నగరం, పిన్'],
    'We are closed right now': ['हम अभी बंद हैं', 'మేము ఇప్పుడు మూసి ఉన్నాము'],
    'Opens at': ['खुलने का समय', 'తెరిచే సమయం'],
    'You can fill your cart now and place your order when we open.': ['आप अभी कार्ट भर सकते हैं और हमारे खुलने पर ऑर्डर दे सकते हैं।', 'మీరు ఇప్పుడే కార్ట్ నింపవచ్చు, మేము తెరిచినప్పుడు ఆర్డర్ ఇవ్వవచ్చు.'],
    'House / flat no., street, area, city, PIN': ['मकान / फ़्लैट नं., गली, इलाका, शहर, पिन', 'ఇంటి / ఫ్లాట్ నం., వీధి, ప్రాంతం, నగరం, పిన్'],
    'Street, Area, Locality': ['गली, इलाका, मोहल्ला', 'వీధి, ప్రాంతం, లొకాలిటీ'],
    'House/Flat/Building': ['मकान / फ़्लैट / बिल्डिंग', 'ఇల్లు / ఫ్లాట్ / భవనం'],
    'Recipient name': ['पाने वाले का नाम', 'స్వీకర్త పేరు'],
    'Please enter your name.': ['कृपया अपना नाम लिखें।', 'దయచేసి మీ పేరు నమోదు చేయండి.'],
    'Please enter your phone number.': ['कृपया अपना फ़ोन नंबर लिखें।', 'దయచేసి మీ ఫోన్ నంబర్ నమోదు చేయండి.'],
    'Please enter your delivery address.': ['कृपया अपना डिलीवरी का पता लिखें।', 'దయచేసి మీ డెలివరీ చిరునామా నమోదు చేయండి.'],
    'Please enter the city.': ['कृपया शहर लिखें।', 'దయచేసి నగరం నమోదు చేయండి.'],
    'Please select a state.': ['कृपया राज्य चुनें।', 'దయచేసి రాష్ట్రాన్ని ఎంచుకోండి.'],
    'Please enter a valid 6-digit pincode.': ['कृपया सही 6 अंकों का पिनकोड लिखें।', 'దయచేసి సరైన 6 అంకెల పిన్‌కోడ్ నమోదు చేయండి.'],
    'Please select a delivery date.': ['कृपया डिलीवरी की तारीख चुनें।', 'దయచేసి డెలివరీ తేదీని ఎంచుకోండి.'],

    // login, sign up, reset
    'Email Address': ['ईमेल पता', 'ఇమెయిల్ చిరునామా'],
    'Keep me logged in': ['मुझे लॉग इन रखें', 'నన్ను లాగిన్‌లో ఉంచండి'],
    'Verify your email': ['अपना ईमेल सत्यापित करें', 'మీ ఇమెయిల్‌ను ధృవీకరించండి'],
    'Check your inbox/spam and click the verification link.': ['अपना इनबॉक्स/स्पैम देखें और सत्यापन लिंक पर क्लिक करें।', 'మీ ఇన్‌బాక్స్/స్పామ్ చూసి, ధృవీకరణ లింక్‌ను నొక్కండి.'],
    'Resend verification email': ['सत्यापन ईमेल दोबारा भेजें', 'ధృవీకరణ ఇమెయిల్ మళ్లీ పంపండి'],
    'or': ['या', 'లేదా'],
    'Continue as guest': ['अतिथि के रूप में जारी रखें', 'అతిథిగా కొనసాగండి'],
    'Continue without logging in': ['बिना लॉगिन किए जारी रखें', 'లాగిన్ లేకుండా కొనసాగండి'],
    "Don't have an account?": ['खाता नहीं है?', 'ఖాతా లేదా?'],
    'Create Account': ['खाता बनाएँ', 'ఖాతా సృష్టించండి'],
    'Create a new account': ['नया खाता बनाएँ', 'కొత్త ఖాతా సృష్టించండి'],
    'Full Name': ['पूरा नाम', 'పూర్తి పేరు'],
    'Mobile Number': ['मोबाइल नंबर', 'మొబైల్ నంబర్'],
    'at least 8 characters': ['कम से कम 8 अक्षर', 'కనీసం 8 అక్షరాలు'],
    'Choose a password': ['पासवर्ड चुनें', 'పాస్‌వర్డ్‌ను ఎంచుకోండి'],
    'Your password': ['आपका पासवर्ड', 'మీ పాస్‌వర్డ్'],
    'Toggle password visibility': ['पासवर्ड दिखाएँ/छिपाएँ', 'పాస్‌వర్డ్ చూపించు/దాచు'],
    'Login to existing account': ['मौजूदा खाते में लॉगिन करें', 'ఉన్న ఖాతాలో లాగిన్ చేయండి'],
    'Check your email!': ['अपना ईमेल देखें!', 'మీ ఇమెయిల్ చూడండి!'],
    "We've sent a verification link.": ['हमने एक सत्यापन लिंक भेजा है।', 'మేము ధృవీకరణ లింక్ పంపాము.'],
    'Click it to activate your account.': ['अपना खाता चालू करने के लिए उस पर क्लिक करें।', 'మీ ఖాతాను యాక్టివేట్ చేయడానికి దాన్ని నొక్కండి.'],
    'By creating an account you agree to our': ['खाता बनाकर आप हमारी', 'ఖాతా సృష్టించడం ద్వారా మీరు మా'],
    'Terms': ['शर्तों', 'నిబంధనలు'],
    'and': ['और', 'మరియు'],
    'Already have an account?': ['पहले से खाता है?', 'ఇప్పటికే ఖాతా ఉందా?'],
    'Back to Login': ['लॉगिन पर वापस', 'లాగిన్‌కు తిరిగి'],
    'Back to login': ['लॉगिन पर वापस', 'లాగిన్‌కు తిరిగి'],
    'Forgot Password?': ['पासवर्ड भूल गए?', 'పాస్‌వర్డ్ మర్చిపోయారా?'],
    "Enter your email address and we'll send you a link to reset your password.": ['अपना ईमेल पता लिखें, हम पासवर्ड बदलने का लिंक भेजेंगे।', 'మీ ఇమెయిల్ చిరునామా నమోదు చేయండి, పాస్‌వర్డ్ రీసెట్ లింక్ పంపుతాము.'],
    "If that email is registered, we've sent a password reset link. Please check your inbox and spam folder.": ['अगर यह ईमेल पंजीकृत है, तो हमने पासवर्ड रीसेट लिंक भेज दिया है। कृपया इनबॉक्स और स्पैम देखें।', 'ఆ ఇమెయిల్ నమోదై ఉంటే, పాస్‌వర్డ్ రీసెట్ లింక్ పంపాము. దయచేసి ఇన్‌బాక్స్ మరియు స్పామ్ చూడండి.'],
    'Resend reset link': ['रीसेट लिंक दोबारा भेजें', 'రీసెట్ లింక్ మళ్లీ పంపండి'],
    'Resend password reset link': ['पासवर्ड रीसेट लिंक दोबारा भेजें', 'పాస్‌వర్డ్ రీసెట్ లింక్ మళ్లీ పంపండి'],
    'Send Reset Link': ['रीसेट लिंक भेजें', 'రీసెట్ లింక్ పంపండి'],
    'Remember your password?': ['पासवर्ड याद आ गया?', 'పాస్‌వర్డ్ గుర్తొచ్చిందా?'],
    'Notice': ['सूचना', 'గమనిక'],
    'Password Reset Successful': ['पासवर्ड बदल गया', 'పాస్‌వర్డ్ రీసెట్ విజయవంతం'],
    'Your password has been updated. Please login with your new password.': ['आपका पासवर्ड बदल दिया गया है। कृपया नए पासवर्ड से लॉगिन करें।', 'మీ పాస్‌వర్డ్ అప్‌డేట్ అయింది. దయచేసి కొత్త పాస్‌వర్డ్‌తో లాగిన్ చేయండి.'],

    'Area in Guntakal': ['गुंतकल में इलाका', 'గుంతకల్లులో ప్రాంతం'],
    'Choose your area': ['अपना इलाका चुनें', 'మీ ప్రాంతాన్ని ఎంచుకోండి'],
    'We deliver only in Guntakal.': ['हम सिर्फ़ गुंतकल में डिलीवरी करते हैं।', 'మేము గుంతకల్లులో మాత్రమే డెలివరీ చేస్తాము.'],
    'Time slot': ['समय', 'సమయం'],
    'You seem to be outside Guntakal. We deliver only in Guntakal.': ['आप गुंतकल से बाहर लग रहे हैं। हम सिर्फ़ गुंतकल में डिलीवरी करते हैं।', 'మీరు గుంతకల్లు బయట ఉన్నట్టు ఉంది. మేము గుంతకల్లులో మాత్రమే డెలివరీ చేస్తాము.'],
    'Sorry, we deliver only in Guntakal (PIN {0}).': ['माफ़ कीजिए, हम सिर्फ़ गुंतकल (PIN {0}) में डिलीवरी करते हैं।', 'క్షమించండి, మేము గుంతకల్లు (PIN {0}) లో మాత్రమే డెలివరీ చేస్తాము.'],
    'Please pick a delivery time slot again.': ['कृपया डिलीवरी का समय दोबारा चुनें।', 'దయచేసి డెలివరీ సమయాన్ని మళ్ళీ ఎంచుకోండి.'],
    'That time slot has passed for today. Please pick another.': ['आज का वह समय निकल चुका है। कोई दूसरा चुनें।', 'ఈరోజుకి ఆ సమయం దాటిపోయింది. వేరేది ఎంచుకోండి.'],
    'Your rating': ['आपकी रेटिंग', 'మీ రేటింగ్'],
    'You can rate only your own delivered orders.': ['आप सिर्फ़ अपने डिलीवर हुए ऑर्डर को रेट कर सकते हैं।', 'మీకు డెలివరీ అయిన ఆర్డర్లకు మాత్రమే రేటింగ్ ఇవ్వగలరు.'],
    'Rate Your Delivery': ['अपनी डिलीवरी को रेट करें', 'మీ డెలివరీకి రేటింగ్ ఇవ్వండి'],
    'Tap a star to rate': ['रेट करने के लिए तारे पर टैप करें', 'రేటింగ్ కోసం నక్షత్రంపై నొక్కండి'],
    'Please tap a star to rate your delivery.': ['डिलीवरी रेट करने के लिए तारे पर टैप करें।', 'డెలివరీకి రేటింగ్ ఇవ్వడానికి నక్షత్రంపై నొక్కండి.'],
    'Arriving by': ['पहुँचने का अनुमानित समय', 'చేరే అంచనా సమయం'],
    'Not listed? Pick the nearest one.': ['सूची में नहीं है? सबसे नज़दीकी चुनें।', 'జాబితాలో లేదా? దగ్గరిది ఎంచుకోండి.'],
    'Please choose your area, or the nearest one.': ['कृपया अपना या सबसे नज़दीकी इलाका चुनें।', 'దయచేసి మీ ప్రాంతం లేదా దగ్గరి ప్రాంతం ఎంచుకోండి.'],
    'As soon as possible': ['जितनी जल्दी हो सके', 'వీలైనంత త్వరగా'],
    '{0}: arriving by about {1}.': ['{0}: लगभग {1} तक पहुँचेगा।', '{0}: సుమారు {1} లోపు చేరుతుంది.'],
    '{0}: arriving tomorrow by about {1}.': ['{0}: कल लगभग {1} तक पहुँचेगा।', '{0}: రేపు సుమారు {1} లోపు చేరుతుంది.'],
    'Pay by any UPI app': ['किसी भी UPI ऐप से भुगतान करें', 'ఏదైనా UPI యాప్‌తో చెల్లించండి'],
    'GPay, PhonePe, Paytm and others': ['GPay, PhonePe, Paytm और अन्य', 'GPay, PhonePe, Paytm మరియు ఇతరాలు'],
    'UPI ID': ['UPI आईडी', 'UPI ఐడీ'],
    'Copy': ['कॉपी करें', 'కాపీ చేయండి'],
    'Copied': ['कॉपी हो गया', 'కాపీ అయింది'],
    'Button not opening? Pay to this UPI ID from your UPI app.': ['बटन नहीं खुल रहा? अपने UPI ऐप से इस UPI आईडी पर भुगतान करें।', 'బటన్ తెరవడం లేదా? మీ UPI యాప్ నుండి ఈ UPI ఐడీకి చెల్లించండి.'],
    'I have paid': ['मैंने भुगतान कर दिया', 'నేను చెల్లించాను'],
    'UPI transaction ID (optional)': ['UPI ट्रांज़ैक्शन आईडी (वैकल्पिक)', 'UPI లావాదేవీ ఐడీ (ఐచ్ఛికం)'],
    'UPI transaction ID': ['UPI ट्रांज़ैक्शन आईडी', 'UPI లావాదేవీ ఐడీ'],
    'Send': ['भेजें', 'పంపండి'],
    'You told us you paid. We will check it before delivery.': ['आपने बताया कि भुगतान हो गया है। डिलीवरी से पहले हम जाँच लेंगे।', 'మీరు చెల్లించినట్లు తెలిపారు. డెలివరీకి ముందు మేము తనిఖీ చేస్తాము.'],
    'Press and hold the UPI ID to copy it.': ['कॉपी करने के लिए UPI आईडी को दबाकर रखें।', 'కాపీ చేయడానికి UPI ఐడీని నొక్కి పట్టుకోండి.'],
    'Pay {0} now with your UPI app, or when your order arrives.': ['{0} अभी अपने UPI ऐप से या ऑर्डर पहुँचने पर दें।', '{0} ఇప్పుడు మీ UPI యాప్‌తో లేదా ఆర్డర్ వచ్చినప్పుడు చెల్లించండి.'],
    'We check your UPI payment before delivery.': ['डिलीवरी से पहले हम आपका UPI भुगतान जाँचते हैं।', 'డెలివరీకి ముందు మేము మీ UPI చెల్లింపును తనిఖీ చేస్తాము.'],
    // tracking, support, guest account and order stages
    'You can cancel an order for 30 minutes after placing it.': ['ऑर्डर देने के 30 मिनट तक आप उसे रद्द कर सकते हैं।', 'ఆర్డర్ చేసిన 30 నిమిషాల వరకు రద్దు చేయవచ్చు.'],
    'Later, message us:': ['उसके बाद हमें संदेश भेजें:', 'ఆ తర్వాత మాకు మెసేజ్ చేయండి:'],
    'Delivery:': ['डिलीवरी:', 'డెలివరీ:'],
    'Placed: {0}': ['ऑर्डर दिया: {0}', 'ఆర్డర్ చేసింది: {0}'],
    'Track Order': ['ऑर्डर ट्रैक करें', 'ఆర్డర్ ట్రాక్ చేయండి'],
    'Enter your Order ID and Phone number to track your delivery.': ['अपनी डिलीवरी ट्रैक करने के लिए ऑर्डर ID और फ़ोन नंबर लिखें।', 'మీ డెలివరీని ట్రాక్ చేయడానికి ఆర్డర్ ID, ఫోన్ నంబర్ రాయండి.'],
    'Order ID': ['ऑर्डर ID', 'ఆర్డర్ ID'],
    'Phone Number': ['फ़ोन नंबर', 'ఫోన్ నంబర్'],
    'e.g. ORD-XXXXXXXX': ['जैसे ORD-XXXXXXXX', 'ఉదా. ORD-XXXXXXXX'],
    'No order found with this Order ID and Phone number.': ['इस ऑर्डर ID और फ़ोन नंबर से कोई ऑर्डर नहीं मिला।', 'ఈ ఆర్డర్ ID, ఫోన్ నంబర్‌తో ఆర్డర్ కనబడలేదు.'],
    'Could not look up order. Please try again.': ['ऑर्डर नहीं खोज पाए। कृपया दोबारा कोशिश करें।', 'ఆర్డర్ వెతకలేకపోయాం. మళ్లీ ప్రయత్నించండి.'],
    'Customer support': ['ग्राहक सहायता', 'కస్టమర్ సపోర్ట్'],
    'Call, message us on WhatsApp, or send a note below.': ['कॉल करें, WhatsApp पर संदेश भेजें, या नीचे लिखें।', 'కాల్ చేయండి, WhatsAppలో మెసేజ్ చేయండి, లేదా కింద రాయండి.'],
    'Send a message': ['संदेश भेजें', 'సందేశం పంపండి'],
    'Tell us what happened and include your Order ID if you have one.': ['क्या हुआ बताइए, और ऑर्डर ID हो तो साथ लिखें।', 'ఏం జరిగిందో చెప్పండి, ఆర్డర్ ID ఉంటే కలిపి రాయండి.'],
    'Name *': ['नाम *', 'పేరు *'],
    'Email *': ['ईमेल *', 'ఇమెయిల్ *'],
    'your@email.com': ['your@email.com', 'your@email.com'],
    'Phone (optional)': ['फ़ोन (ज़रूरी नहीं)', 'ఫోన్ (ఐచ్ఛికం)'],
    'Topic': ['विषय', 'విషయం'],
    'Select a topic': ['विषय चुनें', 'విషయం ఎంచుకోండి'],
    'Order issue': ['ऑर्डर की समस्या', 'ఆర్డర్ సమస్య'],
    'Delivery problem': ['डिलीवरी की समस्या', 'డెలివరీ సమస్య'],
    'Quality concern': ['गुणवत्ता की शिकायत', 'నాణ్యత ఫిర్యాదు'],
    'Account issue': ['खाते की समस्या', 'ఖాతా సమస్య'],
    'Suggestion': ['सुझाव', 'సూచన'],
    'General question': ['सामान्य सवाल', 'సాధారణ ప్రశ్న'],
    'Message *': ['संदेश *', 'సందేశం *'],
    'What can we help with?': ['हम किस तरह मदद करें?', 'మేము ఎలా సహాయం చేయాలి?'],
    'Log in to see your orders and save addresses.': ['अपने ऑर्डर देखने और पते सेव करने के लिए लॉगिन करें।', 'మీ ఆర్డర్లు చూడటానికి, చిరునామాలు సేవ్ చేయటానికి లాగిన్ అవ్వండి.'],
    'Log in or sign up': ['लॉगिन या साइन अप करें', 'లాగిన్ లేదా సైన్ అప్'],
    'Current subtotal:': ['अभी का कुल:', 'ప్రస్తుత మొత్తం:'],
    'Minimum order value:': ['कम से कम ऑर्डर:', 'కనీస ఆర్డర్:'],
    'Edit details': ['और बदलें', 'వివరాలు మార్చండి'],
    'In progress': ['जारी ऑर्डर', 'కొనసాగుతున్నవి'],
    'Pending': ['इंतज़ार में', 'పెండింగ్'],
    'Confirmed': ['पक्का हुआ', 'నిర్ధారించబడింది'],
    'Delivered': ['पहुँच गया', 'డెలివరీ అయింది'],
    'Out for delivery': ['डिलीवरी के लिए निकला', 'డెలివరీకి బయలుదేరింది'],
    'Out for Delivery': ['डिलीवरी के लिए निकला', 'డెలివరీకి బయలుదేరింది'],
    'Placed': ['दिया गया', 'ఆర్డర్ చేశారు'],
    'On the way': ['रास्ते में', 'దారిలో ఉంది'],
    'Customer': ['ग्राहक', 'కస్టమర్'],
    'Delivery Date': ['डिलीवरी की तारीख', 'డెలివరీ తేదీ'],
    'Address': ['पता', 'చిరునామా'],
    'Item': ['सामान', 'వస్తువు'],
    'Qty': ['मात्रा', 'పరిమాణం'],
    'Price': ['भाव', 'ధర'],
    'Items ({0})': ['सामान ({0})', 'వస్తువులు ({0})'],
    'Reason:': ['कारण:', 'కారణం:'],
    'Cancel time over. Call us to change it.': ['रद्द करने का समय निकल गया। बदलने के लिए हमें कॉल करें।', 'రద్దు సమయం ముగిసింది. మార్చడానికి మాకు కాల్ చేయండి.'],
    '1 pc': ['1 नग', '1 పీస్'],
    '1 bunch': ['1 गड्डी', '1 కట్ట'],
    '1 dozen': ['1 दर्जन', '1 డజను'],

    // account
    'Guest': ['अतिथि', 'అతిథి'],
    'Hi, {0}': ['नमस्ते, {0}', 'నమస్తే, {0}'],
    'Track an order': ['ऑर्डर ट्रैक करें', 'ఆర్డర్ ట్రాక్ చేయండి'],
    'Help and support': ['सहायता और सपोर्ट', 'సహాయం మరియు సపోర్ట్'],
    'About FreshSupply': ['FreshSupply के बारे में', 'FreshSupply గురించి'],
    'Help and information': ['सहायता और जानकारी', 'సహాయం మరియు సమాచారం'],
    'Reorder': ['दोबारा ऑर्डर करें', 'మళ్లీ ఆర్డర్ చేయండి'],
    'Submit Rating': ['रेटिंग भेजें', 'రేటింగ్ పంపండి'],
    'Login': ['लॉगिन', 'లాగిన్'],
    'Sign Up': ['साइन अप', 'సైన్ అప్'],
    'Phone number': ['फ़ोन नंबर', 'ఫోన్ నంబర్'],
    'Password': ['पासवर्ड', 'పాస్‌వర్డ్'],
    'Forgot password?': ['पासवर्ड भूल गए?', 'పాస్‌వర్డ్ మర్చిపోయారా?']
  };

  var WEEKDAYS = { Monday: ['सोमवार', 'సోమవారం'], Tuesday: ['मंगलवार', 'మంగళవారం'], Wednesday: ['बुधवार', 'బుధవారం'],
    Thursday: ['गुरुवार', 'గురువారం'], Friday: ['शुक्रवार', 'శుక్రవారం'], Saturday: ['शनिवार', 'శనివారం'], Sunday: ['रविवार', 'ఆదివారం'] };
  var MONTHS = { Jan: ['जन॰', 'జన'], Feb: ['फ़र॰', 'ఫిబ్ర'], Mar: ['मार्च', 'మార్చి'], Apr: ['अप्रै॰', 'ఏప్రి'], May: ['मई', 'మే'], Jun: ['जून', 'జూన్'],
    Jul: ['जुला॰', 'జూలై'], Aug: ['अग॰', 'ఆగ'], Sep: ['सित॰', 'సెప్'], Oct: ['अक्टू॰', 'అక్టో'], Nov: ['नव॰', 'నవం'], Dec: ['दिस॰', 'డిసెం'] };

  // Lines with {0}-style gaps become regular expressions once, up front
  var PLAIN = {};      // exact English line → [hi, te]
  var PATTERNS = [];   // { re, tpl:[hi, te] }
  Object.keys(UI).forEach(function (en) {
    if (en.indexOf('{0}') === -1) { PLAIN[en] = UI[en]; return; }
    var src = en.replace(/[.*+?^$()|[\]\\]/g, '\\$&').replace(/\{(\d)\}/g, '(.+?)');
    PATTERNS.push({ re: new RegExp('^' + src + '$'), tpl: UI[en] });
  });
  PATTERNS.sort(function (a, b) { return b.re.source.length - a.re.source.length; });

  var lang = 'en';
  var store = typeof WeakMap === 'function' ? new WeakMap() : null;

  function idx() { return IDX[lang]; }

  function vegName(text) {
    var key = text.toLowerCase().replace(/\s+/g, ' ').trim();
    var hit = VEG[key];
    if (!hit) {
      var base = key.replace(/\s*\(.*$/, '').trim();
      hit = VEG[base];
    }
    return hit ? hit[idx()] : null;
  }

  function localDate(text) {
    var m = /^([A-Z][a-z]+), (\d{1,2}) ([A-Z][a-z]{2})$/.exec(text);
    if (!m || !MONTHS[m[3]]) return null;
    var day = null;   // "Friday" or "Fri"
    Object.keys(WEEKDAYS).forEach(function (d) { if (d === m[1] || d.slice(0, 3) === m[1]) day = WEEKDAYS[d]; });
    if (!day) return null;
    return day[idx()] + ', ' + m[2] + ' ' + MONTHS[m[3]][idx()];
  }

  /** English line in, translated line out (or null when there is nothing to change). */
  function translate(en) {
    if (!en || lang === 'en') return null;
    var plain = PLAIN[en];
    if (plain) return plain[idx()];
    var veg = vegName(en);
    if (veg) return veg;
    var date = localDate(en);
    if (date) return date;
    for (var i = 0; i < PATTERNS.length; i++) {
      var m = PATTERNS[i].re.exec(en);
      if (m) {
        return PATTERNS[i].tpl[idx()].replace(/\{(\d)\}/g, function (_, n) {
          var part = m[Number(n) + 1];
          return translate(part) || part;   // a vegetable name or date inside the line is translated too
        });
      }
    }
    return null;
  }

  /** Translate with the surrounding spaces kept. */
  function translateKeepingSpace(raw) {
    var lead = raw.match(/^\s*/)[0], trail = raw.match(/\s*$/)[0];
    var core = raw.slice(lead.length, raw.length - trail.length).replace(/\s+/g, ' ');
    var out = translate(core);
    return out === null ? null : lead + out + trail;
  }

  // ── Text nodes ──
  function doText(node) {
    var cur = node.nodeValue, rec = store.get(node), en;
    if (rec && cur === rec.out) en = rec.en;      // still what we wrote: the English is known
    else en = cur;                                // new text from the page
    var out = lang === 'en' ? en : translateKeepingSpace(en);
    if (out === null) out = en;
    if (out !== cur) node.nodeValue = out;
    if (out !== en || rec) store.set(node, { en: en, out: out });
  }

  // ── Attributes ──
  var ATTRS = ['placeholder', 'aria-label', 'title', 'alt'];
  function doAttr(el, name) {
    if (!el.hasAttribute(name)) return;
    var all = store.get(el) || {}, rec = all[name], cur = el.getAttribute(name), en;
    if (rec && cur === rec.out) en = rec.en; else en = cur;
    var out = lang === 'en' ? en : translateKeepingSpace(en);
    if (out === null) out = en;
    if (out !== cur) el.setAttribute(name, out);
    if (out !== en || rec) { all[name] = { en: en, out: out }; store.set(el, all); }
  }

  var SKIP = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1, NOSCRIPT: 1, SVG: 1, svg: 1 };
  function walk(root) {
    if (!root) return;
    if (root.nodeType === 3) { doText(root); return; }
    if (root.nodeType !== 1 || (root.closest && root.closest('[data-no-i18n]'))) return;
    ATTRS.forEach(function (a) { doAttr(root, a); });
    if (SKIP[root.nodeName]) return;   // scripts, styles and text boxes: attributes only (a placeholder), never the content
    for (var n = root.firstChild; n; n = n.nextSibling) walk(n);
    // attributes of descendants are handled as the walk reaches them
  }

  function setTitle() {
    if (!document.documentElement.hasAttribute('data-title-en')) {
      document.documentElement.setAttribute('data-title-en', document.title);
    }
    var en = document.documentElement.getAttribute('data-title-en');
    var m = /^FreshSupply \| (.+)$/.exec(en);
    document.title = (lang !== 'en' && m) ? 'FreshSupply | ' + (translate(m[1]) || m[1]) : en;
  }

  var observer = null;
  function observe() {
    if (observer || !window.MutationObserver) return;
    observer = new MutationObserver(function (list) {
      if (lang === 'en') return;
      list.forEach(function (m) {
        if (m.type === 'childList') m.addedNodes.forEach(walk);
        else if (m.type === 'characterData') doText(m.target);
        else if (m.type === 'attributes') doAttr(m.target, m.attributeName);
      });
    });
    observer.observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS });
  }

  function paintSwitcher() {
    document.querySelectorAll('[data-lang-current]').forEach(function (el) { el.textContent = SHORT[lang]; });
    document.querySelectorAll('[data-lang-option]').forEach(function (b) {
      var on = b.getAttribute('data-lang-option') === lang;
      b.setAttribute('aria-checked', on ? 'true' : 'false');
      b.classList.toggle('is-on', on);
    });
  }

  function setLang(next, save) {
    if (!LANGS[next]) next = 'en';
    lang = next;
    document.documentElement.setAttribute('lang', next);
    if (save !== false) { try { localStorage.setItem(KEY, next); } catch (e) {} }
    if (document.body) { walk(document.body); setTitle(); observe(); }
    paintSwitcher();
  }

  function start() {
    var saved = 'en';
    try { saved = localStorage.getItem(KEY) || 'en'; } catch (e) {}
    document.querySelectorAll('[data-lang-option]').forEach(function (b) {
      b.addEventListener('click', function () { setLang(b.getAttribute('data-lang-option')); });
    });
    setLang(saved, false);
  }

  /** Every way a vegetable may be typed, whatever language is showing: English, Hindi, Telugu. */
  function allNames(name) {
    var key = String(name).toLowerCase().replace(/\s+/g, ' ').trim();
    var hit = VEG[key] || VEG[key.replace(/\s*\(.*$/, '').trim()];
    return hit ? [name].concat(hit) : [name];
  }

  window.fsLang = { set: setLang, get: function () { return lang; }, t: function (s) { return translate(s) || s; }, names: allNames };
  if (!store) return;   // very old browser: stay in English
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
