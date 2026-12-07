<?php
declare(strict_types=1);

/** One policy for imported seed IDs and all new web records. */
final class HospitalIdentifiers
{
    public const KEYS = [
        'PATIENTS'=>'PATIENT_ID', 'DEPARTMENTS'=>'DEPT_ID', 'DOCTORS'=>'DOCTOR_ID',
        'APPOINTMENTS'=>'RECEPTION_ID', 'MEDICAL_RECORDS'=>'RECORD_ID',
        'TEST_ITEMS'=>'TEST_CODE', 'MEDICINES'=>'MED_ID', 'ROOMS'=>'ROOM_ID',
        'BEDS'=>'BED_ID', 'TEST_RECORDS'=>'TEST_ID', 'PRESCRIPTIONS'=>'PRES_ID',
        'ADMISSIONS'=>'ADMIT_ID', 'PAYMENTS'=>'PAY_ID',
    ];
    private const SERIAL = [
        'PATIENTS'=>['T4S26-P',4], 'DEPARTMENTS'=>['T4S26-D',2],
        'DOCTORS'=>['T4S26-DR',3], 'APPOINTMENTS'=>['T4S26-R',4],
        'MEDICAL_RECORDS'=>['T4S26-C',4], 'MEDICINES'=>['T4D26-MD',4],
        'ROOMS'=>['T4D26-R',3],
    ];

    public static function values(string $table, array $values): array
    {
        if (!isset(self::KEYS[$table])) throw new LogicException('Unknown ID table.');
        if ($table === 'TEST_ITEMS') {
            $value = strtoupper(trim((string)($values['TEST_CODE'] ?? '')));
            if (!str_starts_with($value, 'T4D26-')) $value = 'T4D26-' . $value;
            if (!preg_match('/^T4D26-[A-Z0-9][A-Z0-9_-]*$/D', $value) || strlen($value) > 20) {
                throw new RuntimeException('검사 코드는 T4D26- 접두사를 포함해 20자 이내여야 합니다.');
            }
            $values['TEST_CODE'] = $value;
        }
        if ($table === 'BEDS') {
            $number = strtoupper(trim((string)($values['BED_NO'] ?? '')));
            if (!preg_match('/^[A-Z0-9]+$/D', $number)) {
                throw new RuntimeException('병상 번호는 영문 또는 숫자로 입력하세요.');
            }
            if (ctype_digit($number)) $number = str_pad(ltrim($number, '0') ?: '0', 2, '0', STR_PAD_LEFT);
            $values['BED_NO'] = $number;
        }
        return $values;
    }

    /** $reserve(table, pk, prefix, width, bareFirst) must serialize this series. */
    public static function generate(string $table, array $values, callable $reserve): string
    {
        $key = self::KEYS[$table] ?? throw new LogicException('Unknown ID table.');
        if (isset(self::SERIAL[$table])) {
            [$prefix,$width] = self::SERIAL[$table];
            return $reserve($table,$key,$prefix,$width,false);
        }
        if ($table === 'BEDS') {
            $room = (string)($values['ROOM_ID'] ?? '');
            if (!preg_match('/^T4D26-R[0-9]+$/D',$room)) {
                throw new RuntimeException('기존 병실 ID를 먼저 표준 형식으로 변환하세요.');
            }
            $id = $room . '-' . $values['BED_NO'];
            if (strlen($id)>20) throw new RuntimeException('병상 ID가 20자를 초과합니다.');
            return $id;
        }
        $relations = ['TEST_RECORDS'=>['RECORD_ID','T-','C'],
            'PRESCRIPTIONS'=>['RECORD_ID','RX-','C'], 'ADMISSIONS'=>['RECORD_ID','A-','C'],
            'PAYMENTS'=>['RECEPTION_ID','P-','R']];
        if (!isset($relations[$table])) throw new LogicException('No automatic ID policy.');
        [$parent,$kind,$letter] = $relations[$table];
        $id = (string)($values[$parent] ?? '');
        if (!preg_match('/^T4S26-('.$letter.'[0-9]+)$/D',$id,$m)) {
            throw new RuntimeException('연결된 이력 ID를 먼저 표준 형식으로 변환하세요.');
        }
        return $reserve($table,$key,'T4D26-'.$kind.$m[1],2,true);
    }

    public static function canonical(string $table, string $id): bool
    {
        if (isset(self::SERIAL[$table])) {
            [$prefix,$width]=self::SERIAL[$table];
            if ($table === 'MEDICINES') return (bool)preg_match('/^T4D26-[A-Z0-9][A-Z0-9_-]*$/D',$id);
            return (bool)preg_match('/^'.preg_quote($prefix,'/').'[0-9]{'.$width.',}$/D',$id);
        }
        $patterns = ['TEST_ITEMS'=>'T4D26-[A-Z0-9][A-Z0-9_-]*','BEDS'=>'T4D26-R[0-9]+-[A-Z0-9]+',
            'TEST_RECORDS'=>'T4D26-T-C[0-9]+(?:-[0-9]+)?','PRESCRIPTIONS'=>'T4D26-RX-C[0-9]+(?:-[0-9]+)?',
            'ADMISSIONS'=>'T4D26-A-C[0-9]+(?:-[0-9]+)?','PAYMENTS'=>'T4D26-P-R[0-9]+(?:-[0-9]+)?'];
        return isset($patterns[$table]) && (bool)preg_match('/^'.$patterns[$table].'$/D',$id);
    }

    public static function next(string $prefix, int $width, bool $bareFirst, int $last, array $existing): array
    {
        $pattern='/^'.preg_quote($prefix,'/').($bareFirst?'-(\d+)':'(\d+)').'$/D';
        $used=array_fill_keys($existing,true);
        foreach ($existing as $id) {
            if ($bareFirst && $id===$prefix) $last=max($last,1);
            elseif (preg_match($pattern,$id,$m)) $last=max($last,(int)$m[1]);
        }
        do {
            ++$last;
            $id=$bareFirst && $last===1 ? $prefix : $prefix.($bareFirst?'-':'').str_pad((string)$last,$width,'0',STR_PAD_LEFT);
            if (strlen($id)>20) throw new RuntimeException('ID 일련번호가 허용 길이를 초과했습니다.');
        } while(isset($used[$id]));
        return [$id,$last];
    }
}
