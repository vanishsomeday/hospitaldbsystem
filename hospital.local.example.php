<?php
return [
    'dsn' => '//203.249.87.57:1521/orcl',
    'user' => '',
    'password' => '',
    // 웹 계정. 수업 서버가 HTTP만 제공하면 가상 환자 데이터로 시연하세요.
    'app_user' => 'team4',
    'app_password' => '',
    'visit_fee' => 15000,
    'sync_legacy_bed_status' => false,
    // Oracle 컬럼명이 다를 때 README에 나온 별칭만 지정합니다.
    'columns' => [],
    // 기존 Oracle CHECK 값이 다르면 app/Hospital.php의 TERMS와 같은 키로 덮어씁니다.
    'terms' => [],
];
// 학교 우분투 서버에서 SSH로 로그인해서 설정을 다 마쳤습니다. 팀 Oracle계정, 비밀번호와 웹 로그인 계정, 비밀번호 저장했습니다.