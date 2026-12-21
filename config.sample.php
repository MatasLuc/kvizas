<?php
// Nukopijuok į config.php ir įrašyk savo duomenis.
// Paprasčiau: atidaryk install.php naršyklėje – jis šį failą sukurs pats.
return [
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => 'duomenu_baze',
    'db_user' => 'vartotojas',
    'db_pass' => 'slaptazodis',
    // 64 atsitiktiniai šešioliktainiai simboliai. Juo šifruojami PIN kodai.
    // Pakeitus raktą, seni PIN nebeveiks!
    'pin_key' => '',
];
