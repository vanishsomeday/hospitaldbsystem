<?php
declare(strict_types=1);
require __DIR__.'/../app/HospitalIdentifiers.php';
$n=0;
function verify(bool $ok,string $label): void {global $n;if(!$ok)throw new RuntimeException($label);++$n;echo "PASS $label\n";}
$reserve=fn($t,$pk,$p,$w,$bare)=>HospitalIdentifiers::next($p,$w,$bare,0,[])[0];
foreach(['PATIENTS'=>'T4S26-P0001','DEPARTMENTS'=>'T4S26-D01','DOCTORS'=>'T4S26-DR001','APPOINTMENTS'=>'T4S26-R0001','MEDICAL_RECORDS'=>'T4S26-C0001','MEDICINES'=>'T4D26-MD0001','ROOMS'=>'T4D26-R001'] as $t=>$want)verify(HospitalIdentifiers::generate($t,[],$reserve)===$want,"$t format");
verify(HospitalIdentifiers::next('T4S26-P',4,false,0,['T4S26-P0001','T4S26-P0500','P123ABC'])===['T4S26-P0501',501],'continue from highest imported ID');
verify(HospitalIdentifiers::next('T4S26-R',4,false,430,['T4S26-R0420'])===['T4S26-R0431',431],'do not reuse reserved or deleted IDs');
verify(HospitalIdentifiers::next('T4S26-P',4,false,9999,[])===['T4S26-P10000',10000],'grow without truncating 10000');
verify(HospitalIdentifiers::generate('TEST_RECORDS',['RECORD_ID'=>'T4S26-C0351'],$reserve)==='T4D26-T-C0351','test follows record seed format');
verify(HospitalIdentifiers::next('T4D26-T-C0351',2,true,0,['T4D26-T-C0351'])===['T4D26-T-C0351-02',2],'repeat test gets distinct suffix');
verify(HospitalIdentifiers::next('T4D26-RX-C0351',2,true,0,['T4D26-RX-C0351','T4D26-RX-C0351-03'])===['T4D26-RX-C0351-04',4],'preserve imported suffix maximum');
verify(HospitalIdentifiers::generate('PAYMENTS',['RECEPTION_ID'=>'T4S26-R0427'],$reserve)==='T4D26-P-R0427','payment follows reception');
verify(HospitalIdentifiers::generate('ADMISSIONS',['RECORD_ID'=>'T4S26-C0357'],$reserve)==='T4D26-A-C0357','admission follows record');
$bed=HospitalIdentifiers::values('BEDS',['ROOM_ID'=>'T4D26-R712','BED_NO'=>'1']);
verify($bed['BED_NO']==='01'&&HospitalIdentifiers::generate('BEDS',$bed,$reserve)==='T4D26-R712-01','bed follows room and normalized number');
verify(HospitalIdentifiers::values('TEST_ITEMS',['TEST_CODE'=>'cbc'])['TEST_CODE']==='T4D26-CBC','catalog prefix normalized once');
verify(HospitalIdentifiers::values('TEST_ITEMS',['TEST_CODE'=>'T4D26-CBC'])['TEST_CODE']==='T4D26-CBC','catalog prefix not duplicated');
verify(HospitalIdentifiers::canonical('MEDICINES','T4D26-APAP-S'),'preserve existing medicine business codes');
verify(HospitalIdentifiers::canonical('TEST_RECORDS','T4D26-T-C0001-02'),'recognize repeated clinical IDs');
verify(!HospitalIdentifiers::canonical('PATIENTS','PCCAF8F981E34872D219'),'detect actual legacy random patient');
try{HospitalIdentifiers::generate('ADMISSIONS',['RECORD_ID'=>'MR123'],$reserve);verify(false,'reject unconverted parent');}catch(RuntimeException $e){verify(true,'reject unconverted parent');}
try{HospitalIdentifiers::next(str_repeat('X',19),4,false,0,[]);verify(false,'length overflow');}catch(RuntimeException $e){verify(true,'length overflow rejected');}
echo "All $n identifier policy checks passed.\n";
