<?php

namespace App\Support;

/** GST state codes (the first two digits of a GSTIN) and the state names used in FNA. */
class StateCodes
{
    const CODES = ['Jammu and Kashmir' => '01', 'Himachal Pradesh' => '02', 'Punjab' => '03', 'Chandigarh' => '04', 'Uttarakhand' => '05', 'Haryana' => '06', 'Delhi' => '07',
        'Rajasthan' => '08', 'Uttar Pradesh' => '09', 'Bihar' => '10', 'Sikkim' => '11', 'Arunachal Pradesh' => '12', 'Nagaland' => '13', 'Manipur' => '14', 'Mizoram' => '15',
        'Tripura' => '16', 'Meghalaya' => '17', 'Assam' => '18', 'West Bengal' => '19', 'Jharkhand' => '20', 'Odisha' => '21', 'Chhattisgarh' => '22', 'Madhya Pradesh' => '23',
        'Gujarat' => '24', 'Daman and Diu' => '25', 'Dadra and Nagar Haveli and Daman and Diu' => '26', 'Maharashtra' => '27', 'Karnataka' => '29', 'Goa' => '30',
        'Lakshadweep' => '31', 'Kerala' => '32', 'Tamil Nadu' => '33', 'Puducherry' => '34', 'Andaman and Nicobar Islands' => '35', 'Telangana' => '36', 'Andhra Pradesh' => '37', 'Ladakh' => '38'];

    /** Two-digit code for a state name (case and "&" tolerant); null if not recognised. */
    public static function code($name)
    {
        $n = strtolower(trim(str_replace('&', 'and', (string) $name)));
        foreach (self::CODES as $k => $c) { if (strtolower($k) === $n) { return $c; } }
        return null;
    }
}
