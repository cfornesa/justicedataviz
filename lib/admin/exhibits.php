<?php
declare(strict_types=1);

/** Declarations describe the intended schedule, not the host's cron inventory. */
function jdv_admin_exhibits(): array
{
    return [
        'police-murders' => ['status'=>'police-murders', 'place'=>'host', 'cron'=>'0 8 * * 1',
            'script'=>'scripts/cron_refresh_police.php', 'args'=>[], 'gate'=>true],
        'government-killings' => ['status'=>'government-killings', 'place'=>'off-host', 'cron'=>null,
            'script'=>'scripts/build_tmk.py', 'args'=>['--events','--annual','--output'], 'gate'=>false],
        'gaza' => ['status'=>'gaza', 'place'=>'host', 'cron'=>'0 12 * * *',
            'script'=>'scripts/pull_gaza.php', 'args'=>['--layer=all'], 'gate'=>false],
        'media-mentions' => ['status'=>'media-mentions', 'place'=>'host', 'cron'=>'30 14 * * 1',
            'script'=>'scripts/pull_media.php', 'args'=>[], 'gate'=>false],
        'ice' => ['status'=>'ice', 'place'=>'off-host', 'cron'=>null,
            'script'=>'scripts/build_ice.py', 'args'=>['--start','--end','--ddp-release','--ddp-total-source','--vera','--vera-commit','--output-dir'], 'gate'=>false],
        'incarceration' => ['status'=>'incarceration', 'place'=>'off-host', 'cron'=>null,
            'script'=>'scripts/build_vera.py', 'args'=>['--source','--output-dir'],
            'additional_scripts'=>['scripts/build_bjs.py'=>['--source','--output']], 'gate'=>false],
    ];
}
