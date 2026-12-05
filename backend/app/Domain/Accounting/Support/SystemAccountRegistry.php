<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Enums\AccountClassification;
use App\Domain\Accounting\Enums\NormalBalance;

/**
 * Minimal system chart definitions — not customer-specific and not automatic posting instructions.
 */
final class SystemAccountRegistry
{
    /** Seeded accounts that hold money. */
    public const CASH_KINDS = ['1000' => 'cash', '1010' => 'bank'];

    /**
     * @return list<array{
     *     code: string,
     *     name: string,
     *     name_hi: string,
     *     name_gu: string,
     *     classification: AccountClassification,
     *     normal_balance: NormalBalance
     * }>
     */
    public static function definitions(): array
    {
        return [
            self::def('1000', 'Cash', 'नकद', 'રોકડ', AccountClassification::Asset, NormalBalance::Debit),
            self::def('1010', 'Bank', 'बैंक', 'બેંક', AccountClassification::Asset, NormalBalance::Debit),
            self::def('1100', 'Party receivables', 'पार्टी प्राप्य', 'પાર્ટી પ્રાપ્ય', AccountClassification::Asset, NormalBalance::Debit),
            self::def('1200', 'Driver advances', 'ड्राइवर अग्रिम', 'ડ્રાઇવર એડવાન્સ', AccountClassification::Asset, NormalBalance::Debit),
            self::def('1210', 'Driver salary advances', 'ड्राइवर वेतन अग्रिम', 'ડ્રાઇવર પગાર એડવાન્સ', AccountClassification::Asset, NormalBalance::Debit),
            self::def('1300', 'FASTag prepaid balance', 'फास्टैग प्रीपेड', 'ફાસ્ટેગ પ્રીપેડ', AccountClassification::Asset, NormalBalance::Debit),
            self::def('1400', 'Other receivables', 'अन्य प्राप्य', 'અન્ય પ્રાપ્ય', AccountClassification::Asset, NormalBalance::Debit),
            self::def('1500', 'Vehicle assets', 'वाहन संपत्ति', 'વાહન અસ્કયામત', AccountClassification::Asset, NormalBalance::Debit),

            self::def('2000', 'Fuel pump payables', 'पंप देय', 'પંપ દેય', AccountClassification::Liability, NormalBalance::Credit),
            self::def('2100', 'Driver salary payable', 'ड्राइवर वेतन देय', 'ડ્રાઇવર પગાર દેય', AccountClassification::Liability, NormalBalance::Credit),
            self::def('2110', 'Driver compensation payable', 'ड्राइवर मुआवजा देय', 'ડ્રાઇવર વળતર દેય', AccountClassification::Liability, NormalBalance::Credit),
            self::def('2200', 'Driver reimbursement payable', 'ड्राइवर प्रतिपूर्ति देय', 'ડ્રાઇવર રીઇમ્બર્સમેન્ટ દેય', AccountClassification::Liability, NormalBalance::Credit),
            self::def('2300', 'Customer advances', 'ग्राहक अग्रिम', 'ગ્રાહક એડવાન્સ', AccountClassification::Liability, NormalBalance::Credit),
            self::def('2400', 'Partner payable', 'पार्टनर देय', 'પાર્ટનર દેય', AccountClassification::Liability, NormalBalance::Credit),
            self::def('2500', 'Vehicle loan liability', 'वाहन ऋण देयता', 'વાહન લોન જવાબદારી', AccountClassification::Liability, NormalBalance::Credit),
            self::def('2510', 'Cash credit facility liability', 'नकद ऋण सुविधा देयता', 'કેશ ક્રેડિટ સુવિધા જવાબદારી', AccountClassification::Liability, NormalBalance::Credit),
            self::def('2600', 'Other payables', 'अन्य देय', 'અન્ય દેય', AccountClassification::Liability, NormalBalance::Credit),

            self::def('3000', 'Opening balance offset', 'प्रारंभिक शेष ऑफ़सेट', 'ઓપનિંગ બેલેન્સ ઑફસેટ', AccountClassification::Equity, NormalBalance::Credit),
            self::def('3100', 'Partner capital', 'पार्टनर पूंजी', 'પાર્ટનર મૂડી', AccountClassification::Equity, NormalBalance::Credit),
            self::def('3200', 'Retained earnings', 'प्रतिधारित आय', 'રિટેન્ડ અર્નિંગ્સ', AccountClassification::Equity, NormalBalance::Credit),

            self::def('4000', 'Freight income', 'भाड़ा आय', 'ભાડું આવક', AccountClassification::Income, NormalBalance::Credit),
            self::def('4100', 'Other transport income', 'अन्य परिवहन आय', 'અન્ય પરિવહન આવક', AccountClassification::Income, NormalBalance::Credit),

            self::def('5000', 'Diesel expense', 'डीजल खर्च', 'ડીઝલ ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5010', 'Loading labour', 'लोडिंग मजदूरी', 'લોડિંગ મજૂરી', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5020', 'Unloading labour', 'अनलोडिंग मजदूरी', 'અનલોડિંગ મજૂરી', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5030', 'Toll expense', 'टोल खर्च', 'ટોલ ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5040', 'Parking expense', 'पार्किंग खर्च', 'પાર્કિંગ ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5050', 'Entry fee expense', 'एंट्री शुल्क', 'એન્ટ્રી ફી ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5060', 'Gate pass fee expense', 'गेट पास शुल्क', 'ગેટ પાસ ફી ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5070', 'Weighbridge expense', 'वजनकांटा खर्च', 'વજનકાંટા ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5100', 'Driver salary expense', 'ड्राइवर वेतन', 'ડ્રાઇવર પગાર ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5110', 'Driver allowance expense', 'ड्राइवर भत्ता', 'ડ્રાઇવર ભથ્થું ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5120', 'Daily-rate driver wages', 'वर्धी मजदूरी', 'વર્ધી મજૂરી', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5200', 'Maintenance expense', 'मेंटेनेंस खर्च', 'મેન્ટેનન્સ ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5210', 'Insurance expense', 'बीमा खर्च', 'વીમો ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5300', 'Loan interest expense', 'ऋण ब्याज', 'લોન વ્યાજ ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5310', 'Cash credit interest expense', 'नकद ऋण ब्याज', 'કેશ ક્રેડિટ વ્યાજ ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5400', 'Trip operating expense', 'ट्रिप संचालन खर्च', 'ટ્રિપ સંચાલન ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
            self::def('5900', 'Other operating expense', 'अन्य संचालन खर्च', 'અન્ય સંચાલન ખર્ચ', AccountClassification::Expense, NormalBalance::Debit),
        ];
    }

    /**
     * @return array{
     *     code: string,
     *     name: string,
     *     name_hi: string,
     *     name_gu: string,
     *     classification: AccountClassification,
     *     normal_balance: NormalBalance
     * }
     */
    private static function def(
        string $code,
        string $name,
        string $nameHi,
        string $nameGu,
        AccountClassification $classification,
        NormalBalance $normalBalance,
    ): array {
        return [
            'code' => $code,
            'name' => $name,
            'name_hi' => $nameHi,
            'name_gu' => $nameGu,
            'classification' => $classification,
            'normal_balance' => $normalBalance,
        ];
    }
}
