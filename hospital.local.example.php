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
    // 앱은 신규 병상에 운영, 중지 시 운영중지를 기록합니다. 다른 CHECK를 사용하는 설치는 README의 terms 설정을 참고하세요.
    'terms' => [],
];
// 학교 우분투 서버에서 SSH로 로그인해서 설정을 다 마쳤습니다. 팀 Oracle계정, 비밀번호와 웹 로그인 계정, 비밀번호 저장했습니다.