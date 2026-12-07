/**
 * Readable names for the codes the API returns: audit actions, subscription events, statuses and
 * report groups. A code with its own wording is listed in `exact`; any other code is built from
 * `words`, so a code the API adds later still reads as words instead of `snake.case`.
 */
type Entry = readonly [en: string, hi: string, gu: string]

const exact: Record<string, Entry> = {
  auth_platform_login: ['Signed in to Super Admin', 'सुपर एडमिन में साइन इन', 'સુપર એડમિનમાં સાઇન ઇન'],
  auth_platform_logout: ['Signed out of Super Admin', 'सुपर एडमिन से साइन आउट', 'સુપર એડમિનમાંથી સાઇન આઉટ'],
  auth_mobile_login: ['Signed in on mobile', 'मोबाइल पर साइन इन', 'મોબાઇલ પર સાઇન ઇન'],
  auth_mobile_logout: ['Signed out on mobile', 'मोबाइल पर साइन आउट', 'મોબાઇલ પર સાઇન આઉટ'],
  checkout_started: ['Checkout started', 'चेकआउट शुरू हुआ', 'ચેકઆઉટ શરૂ થયું'],
  complimentary_granted: ['Free access granted', 'मुफ़्त ऐक्सेस दिया गया', 'મફત ઍક્સેસ આપ્યું'],
  complimentary_extended: ['Free access extended', 'मुफ़्त ऐक्सेस बढ़ाया गया', 'મફત ઍક્સેસ લંબાવ્યું'],
  complimentary_updated: ['Free access changed', 'मुफ़्त ऐक्सेस बदला गया', 'મફત ઍક્સેસ બદલાયું'],
  complimentary_revoked: ['Free access revoked', 'मुफ़्त ऐक्सेस वापस लिया गया', 'મફત ઍક્સેસ રદ કર્યું'],
  complimentary_converted_to_paid: ['Converted to paid', 'सशुल्क में बदला गया', 'પેઇડમાં બદલ્યું'],
  pending_payment: ['Awaiting payment', 'भुगतान बाकी', 'ચુકવણી બાકી'],
  trial_active: ['On trial', 'ट्रायल पर', 'ટ્રાયલ પર'],
  trial_expired: ['Trial ended', 'ट्रायल समाप्त', 'ટ્રાયલ પૂરો'],
  past_due: ['Past due', 'बकाया', 'મુદત વીતી'],
  in_progress: ['In progress', 'जारी', 'ચાલુ'],
  trial_expiry: ['Trial ends', 'ट्रायल समाप्ति', 'ટ્રાયલ સમાપ્તિ'],
  period_expiry: ['Paid period ends', 'सशुल्क अवधि समाप्ति', 'પેઇડ અવધિ સમાપ્તિ'],
  complimentary_expiry: ['Free access ends', 'मुफ़्त ऐक्सेस समाप्ति', 'મફત ઍક્સેસ સમાપ્તિ'],
}

const words: Record<string, Entry> = Object.fromEntries(`
account|account|खाता|ખાતું
accounting|accounting|लेखा|હિસાબ
accrued|accrued|उपार्जित|ઉપાર્જિત
acquisition|acquisition|खरीद|ખરીદી
activated|activated|सक्रिय|સક્રિય
active|active|सक्रिय|સક્રિય
added|added|जोड़ा|ઉમેર્યું
admin|admin|एडमिन|એડમિન
advance|advance|अग्रिम|એડવાન્સ
aggregate|aggregate|समेकित|એકત્રિત
all|all|सभी|બધા
allocated|allocated|आवंटित|ફાળવ્યું
approved|approved|स्वीकृत|મંજૂર
archived|archived|संग्रहीत|આર્કાઇવ
assigned|assigned|सौंपा|સોંપ્યું
attachment|attachment|अटैचमेंट|જોડાણ
auth|sign-in|साइन-इन|સાઇન-ઇન
authorized|authorized|अधिकृत|અધિકૃત
balance|balance|शेष|બાકી રકમ
batch|batch|बैच|બૅચ
branch|branch|शाखा|શાખા
calculated|calculated|गणना की|ગણતરી કરી
cancelled|cancelled|रद्द|રદ
capital|capital|पूंजी|મૂડી
cash|cash|नकद|રોકડ
category|category|श्रेणी|શ્રેણી
change|change|बदलाव|ફેરફાર
changed|changed|बदला|બદલ્યું
checked|checked|जाँचा|તપાસ્યું
checkout|checkout|चेकआउट|ચેકઆઉટ
classified|classified|वर्गीकृत|વર્ગીકૃત
codes|codes|कोड|કોડ
company|company|कंपनी|કંપની
compensation|compensation|पारिश्रमिक|વળતર
completed|completed|पूर्ण|પૂર્ણ
complimentary|free access|मुफ़्त ऐक्सेस|મફત ઍક્સેસ
configured|configured|कॉन्फ़िगर|ગોઠવ્યું
conflict|conflict|टकराव|ટકરાવ
connection|connection|कनेक्शन|કનેક્શન
consent|consent|सहमति|સંમતિ
created|created|बनाया|બનાવ્યું
credit|credit|क्रेडिट|ક્રેડિટ
current|current|चालू|ચાલુ
deactivated|deactivated|निष्क्रिय|નિષ્ક્રિય
delete|deletion|विलोपन|કાઢવું
deleted|deleted|हटाया|કાઢી નાખ્યું
device|device|डिवाइस|ડિવાઇસ
diesel|diesel|डीज़ल|ડીઝલ
discarded|discarded|त्यागा|રદબાતલ
document|document|दस्तावेज़|દસ્તાવેજ
draft|draft|ड्राफ़्ट|ડ્રાફ્ટ
driver|driver|ड्राइवर|ડ્રાઇવર
enabled|enabled|चालू किया|ચાલુ કર્યું
ended|ended|समाप्त|સમાપ્ત
enforcement|enforcement|प्रवर्तन|અમલ
entered|entered|दर्ज|દાખલ
entity|record|रिकॉर्ड|રેકોર્ડ
evidence|evidence|प्रमाण|પુરાવો
expense|expense|खर्च|ખર્ચ
expired|expired|समाप्त|સમાપ્ત
extended|extended|बढ़ाया|લંબાવ્યું
failed|failed|विफल|નિષ્ફળ
fastag|FASTag|FASTag|FASTag
feature|feature|सुविधा|સુવિધા
fixed|fixed|निश्चित|સ્થિર
fuel|fuel|ईंधन|ઇંધણ
generated|generated|बनाए|બનાવ્યા
gps|GPS|GPS|GPS
granted|granted|दिया|આપ્યું
group|group|समूह|જૂથ
identity|identity|पहचान|ઓળખ
invited|invited|आमंत्रित|આમંત્રિત
invoice|invoice|इनवॉइस|ઇન્વૉઇસ
issued|issued|जारी|જારી
journal|journal|जर्नल|જર્નલ
link|link|लिंक|લિંક
load|load|लोड|લોડ
loan|loan|ऋण|લોન
locked|locked|लॉक|લૉક
login|login|लॉगिन|લૉગિન
logo|logo|लोगो|લૉગો
logout|logout|लॉगआउट|લૉગઆઉટ
manual|manual|मैनुअल|મેન્યુઅલ
map|map|मैप|મેપ
mapping|mapping|मैपिंग|મેપિંગ
member|member|सदस्य|સભ્ય
membership|membership|सब्सक्रिप्शन|સભ્યપદ
mfa|MFA|MFA|MFA
mileage|mileage|माइलेज|માઇલેજ
mobile|mobile|मोबाइल|મોબાઇલ
movement|movement|आवागमन|હેરફેર
odometer|odometer|ओडोमीटर|ઓડોમીટર
online|online|ऑनलाइन|ઓનલાઇન
only|only|केवल|માત્ર
open|open|खुला|ખુલ્લું
opening|opening|प्रारंभिक|શરૂઆતી
paid|paid|भुगतान|ચૂકવેલ
partner|partner|साझेदार|ભાગીદાર
partnership|partnership|साझेदारी|ભાગીદારી
party|party|पार्टी|પાર્ટી
password|password|पासवर्ड|પાસવર્ડ
payable|payable|देय|ચૂકવવાપાત્ર
payment|payment|भुगतान|ચુકવણી
pending|pending|लंबित|બાકી
period|period|अवधि|અવધિ
plan|plan|प्लान|પ્લાન
platform|platform|प्लेटफ़ॉर्म|પ્લેટફોર્મ
posted|posted|पोस्ट|પોસ્ટ
prepared|prepared|तैयार|તૈયાર
profile|profile|प्रोफ़ाइल|પ્રોફાઇલ
pump|pump|पंप|પંપ
purged|purged|साफ़ किया|સાફ કર્યું
push|upload|अपलोड|અપલોડ
rate|rate|दर|દર
reactivated|reactivated|पुनः सक्रिय|ફરી સક્રિય
read|read|पढ़ा|વાંચ્યું
reading|reading|रीडिंग|રીડિંગ
reauthentication|re-verification|पुनः सत्यापन|ફરી ચકાસણી
receipt|receipt|रसीद|રસીદ
receivable|receivable|प्राप्य|લેણું
recharge|recharge|रीचार्ज|રિચાર્જ
recognized|recognized|मान्य|માન્ય
recon|reconciliation|मिलान|મેળવણી
reconcile|reconciliation|मिलान|મેળવણી
recorded|recorded|दर्ज|નોંધ્યું
recovery|recovery|रिकवरी|રિકવરી
refund|refund|रिफ़ंड|રિફંડ
registered|registered|पंजीकृत|નોંધાયેલ
reminder|reminder|अनुस्मारक|રિમાઇન્ડર
replacement|replacement|प्रतिस्थापन|બદલી
requested|requested|अनुरोधित|વિનંતી કરી
reset|reset|रीसेट|રીસેટ
resolved|resolved|हल|ઉકેલ્યું
restored|restored|बहाल|પુનઃસ્થાપિત
retention|retention|रिटेंशन|જાળવણી
retrieve|retrieval|प्राप्ति|મેળવણ
returned|returned|लौटाया|પરત
reversed|reversed|उलटा|રિવર્સ
revoked|revoked|रद्द|રદ
role|role|भूमिका|ભૂમિકા
route|route|रूट|રૂટ
run|run|चलाया|ચલાવ્યું
salary|salary|वेतन|પગાર
seeded|set up|स्थापित|સેટ કર્યું
session|session|सत्र|સત્ર
settings|settings|सेटिंग|સેટિંગ
settlement|settlement|निपटान|પતાવટ
staged|staged|तैयार|તૈયાર
started|started|शुरू|શરૂ
statement|statement|स्टेटमेंट|સ્ટેટમેન્ટ
stop|stop|पड़ाव|સ્ટોપ
stopped|stopped|रोका|રોક્યું
stored|stored|सहेजा|સાચવ્યું
subscription|subscription|सब्सक्रिप्शन|સબ્સ્ક્રિપ્શન
superseded|replaced|बदला गया|બદલાયું
suspended|suspended|निलंबित|સસ્પેન્ડ
sync|sync|सिंक|સિંક
system|system|सिस्टम|સિસ્ટમ
tank|tank|टैंक|ટાંકી
test|test|परीक्षण|ટેસ્ટ
to|to|में|માં
toll|toll|टोल|ટોલ
transaction|transaction|लेन-देन|વ્યવહાર
transferred|transferred|स्थानांतरित|ટ્રાન્સફર
trial|trial|ट्रायल|ટ્રાયલ
trip|trip|ट्रिप|ટ્રિપ
unassigned|unassigned|हटाया|સોંપણી હટાવી
updated|updated|अपडेट|અપડેટ
uploaded|uploaded|अपलोड|અપલોડ
upserted|saved|सहेजा|સાચવ્યું
used|used|उपयोग|વપરાયું
user|user|उपयोगकर्ता|યુઝર
vehicle|vehicle|वाहन|વાહન
verified|verified|सत्यापित|ચકાસ્યું
version|version|संस्करण|આવૃત્તિ
webhook|webhook|वेबहुक|વેબહુક
withdrawn|withdrawn|वापस लिया|પાછું ખેંચ્યું
waiting|waiting|प्रतीक्षा में|રાહ જુએ છે
closed|closed|बंद|બંધ
failure|failure|विफलता|નિષ્ફળતા
`.trim().split('\n').map((line) => {
  const [key, en, hi, gu] = line.split('|')
  return [key, [en, hi, gu] as Entry]
}))

function column(language: string): 0 | 1 | 2 {
  if (language.startsWith('hi')) return 1
  return language.startsWith('gu') ? 2 : 0
}

export function codeLabel(code: string | null | undefined, language: string): string {
  if (!code) return ''
  const at = column(language)
  const bare = code.replace(/^saas\./, '')
  const whole = exact[bare.replace(/\./g, '_')]
  if (whole) return whole[at]
  const phrase = (part: string) => part.split('_').map((word) => words[word]?.[at] ?? word).join(' ')
  const [head, ...rest] = bare.split('.')
  const text = rest.length ? `${phrase(head)}: ${phrase(rest.join('_'))}` : phrase(head)
  return text.charAt(0).toUpperCase() + text.slice(1)
}

/** Server notification bodies end in an event code ("Company · complimentary.updated"). */
export function readableText(text: string, language: string): string {
  return text
    .replace(/\b[a-z]+(?:_[a-z]+)*(?:\.[a-z]+(?:_[a-z]+)*)+$/, (code) => codeLabel(code, language))
    .replace(/\b[a-z]+(?:_[a-z]+)+\b/g, (code) => codeLabel(code, language).toLowerCase())
}

/** "App\Domain\Sync\Models\SyncDevice" reads as "Sync device". */
export function resourceLabel(type: string | null | undefined, language: string): string {
  if (!type) return ''
  const name = type.split('\\').pop()!.replace(/([a-z])([A-Z])/g, '$1_$2').toLowerCase()
  return codeLabel(name.replace(/^saa_?s_/, ''), language)
}

/** One line for an already redacted audit record; the event page keeps the full record. */
export function recordSummary(record: unknown): string {
  if (!record || typeof record !== 'object') return ''
  return Object.entries(record).map(([key, value]) => {
    const name = key.replace(/_/g, ' ')
    if (value === null || value === '') return `${name}: —`
    if (Array.isArray(value)) return `${name}: ${value.length}`
    return typeof value === 'object' ? `${name}: …` : `${name}: ${String(value)}`
  }).join(' · ')
}
