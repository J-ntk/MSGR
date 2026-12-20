<?php
/** MSGR read-only marketing reports. No ad mutations, personal data export, or tracking changes. */
declare(strict_types=1);
require __DIR__ . '/inc/core.php';
require __DIR__ . '/inc/content.php';
require __DIR__ . '/inc/layout.php';
if (!msgr_configured()) { redirect('/admin/'); }
$me = require_login();
$isAdmin = $me['role'] === 'admin';
header('Cache-Control: no-store, private');

function mr_providers(): array {
    $google = ['client_id'=>'OAuth client ID','client_secret'=>'OAuth client secret','refresh_token'=>'OAuth refresh token'];
    return [
        'ga4'=>['Google Analytics 4', ['property_id'=>'Числовой GA4 Property ID']+$google],
        'gads'=>['Google Ads', ['customer_id'=>'Customer ID (без дефисов)','campaign_ids'=>'ID кампаний MSGR через запятую','manager_id'=>'Manager ID (необязательно)']+$google],
        'gsc'=>['Google Search Console', ['site'=>'Точный адрес ресурса, например sc-domain:mystudygr.com']+$google],
        'ym'=>['Яндекс Метрика', ['counter_id'=>'ID счётчика','oauth_token'=>'OAuth token (read only)']],
        'yd'=>['Яндекс Директ', ['oauth_token'=>'OAuth token (только отчёты)']],
        'meta'=>['Meta Ads', ['account_id'=>'ID рекламного аккаунта (без act_)','campaign_ids'=>'ID кампаний MSGR через запятую','graph_version'=>'Версия Graph API (например v27.0)','access_token'=>'Access token (ads_read)']],
    ];
}
function mr_private_dir(): string {
    $base = realpath(msgr_data_dir());
    $root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    if (!$base || !$root || $base === $root || strpos($base, $root . DIRECTORY_SEPARATOR) === 0) {
        throw new RuntimeException('Для отчётов необходим приватный каталог вне public_html.');
    }
    $dir = $base . '/marketing';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) throw new RuntimeException('Не удалось создать приватный каталог.');
    if (is_link($dir) || realpath($dir) !== $dir) throw new RuntimeException('Небезопасный путь хранения.');
    return $dir;
}
function mr_read(string $path): array {
    if (!is_file($path)) return [];
    $decoded = json_decode((string)file_get_contents($path), true);
    return is_array($decoded) ? $decoded : [];
}
// Reuse existing read-only Metrica credentials; no Direct campaign-management token.
function mr_provider_config(string $storage, string $p): array {
    if (!$storage) return [];
    if ($p!=='yd') return mr_read($storage.'/'.$p.'.json');
    $yd=mr_read($storage.'/yd.json');
    if (empty($yd['oauth_token'])) return [];
    return ['oauth_token'=>$yd['oauth_token'],'campaign_ids'=>'717779131','client_login'=>'mystudygr','currency'=>'EUR'];
}
function mr_write(string $path, array $data): void {
    $tmp = tempnam(dirname($path), '.report-');
    if ($tmp === false) throw new RuntimeException('Не удалось сохранить данные.');
    try {
        chmod($tmp, 0600);
        if (file_put_contents($tmp, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), LOCK_EX) === false || !rename($tmp, $path))
            throw new RuntimeException('Не удалось сохранить данные.');
    } finally { if (is_file($tmp)) @unlink($tmp); }
}
function mr_ids(string $value): array {
    $a = preg_split('/\s*,\s*/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
    if (!$a || count($a)>50) throw new RuntimeException('Укажите от 1 до 50 ID кампаний.');
    foreach ($a as $id) if (!preg_match('/^\d{1,20}$/D', $id)) throw new RuntimeException('ID должны содержать только цифры.');
    return array_values(array_unique($a));
}
function mr_id(string $value): string {
    if (!preg_match('/^\d{1,20}$/D', $value)) throw new RuntimeException('Некорректный числовой ID.');
    return $value;
}
function mr_validate(string $p, array $cfg): void {
    foreach (mr_providers()[$p][1] as $k => $label) {
        if (in_array($k, ['manager_id','client_login'], true) && empty($cfg[$k])) continue;
        if (empty($cfg[$k])) throw new RuntimeException('Заполните все обязательные поля.');
        if (preg_match('/[\r\n\x00]/', $cfg[$k])) throw new RuntimeException('Некорректное значение.');
    }
    foreach (['property_id','counter_id','customer_id','manager_id','account_id'] as $k) if (!empty($cfg[$k])) mr_id($cfg[$k]);
    if (isset($cfg['campaign_ids'])) mr_ids($cfg['campaign_ids']);
    if (isset($cfg['currency']) && !preg_match('/^[A-Z]{3}$/D', $cfg['currency'])) throw new RuntimeException('Укажите код валюты ISO.');
    if (isset($cfg['graph_version']) && !preg_match('/^v\d{1,2}\.\d+$/D', $cfg['graph_version'])) throw new RuntimeException('Некорректная версия Graph API.');
    if ($p==='gsc' && !in_array($cfg['site'], ['sc-domain:mystudygr.com','https://mystudygr.com/','https://www.mystudygr.com/'], true)) throw new RuntimeException('Выберите ресурс mystudygr.com.');
}
function mr_http(string $url, array $headers, $body=null, bool $json=true) {
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL не установлен.');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>$headers, CURLOPT_CONNECTTIMEOUT=>4,
        CURLOPT_TIMEOUT=>12, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
    ]);
    if ($body!==null) curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body]);
    $raw = curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if ($status===201 || $status===202) throw new RuntimeException('Отчёт ещё формируется. Повторите позже.');
    if ($raw===false || $status<200 || $status>=300) {
        $reason='';
        if ($raw!==false && strpos($url,'https://api.direct.yandex.com/')===0) {
            $err=json_decode($raw,true); $code=$err['error']['error_code']??'';
            if (is_numeric($code)) $reason=': код '.(int)$code;
        }
        if ($raw!==false && strpos($url,'https://api-metrika.yandex.net/')===0) {
            $err=json_decode($raw,true);
            $type=$err['errors'][0]['error_type']??'';
            if (is_string($type) && preg_match('/^[a-zA-Z0-9_.-]{1,60}$/D',$type)) $reason=': '.$type;
        }
        throw new RuntimeException('API недоступен или нет прав (HTTP '.$status.$reason.'). Проверьте доступ и настройки.');
    }
    if (!$json) return $raw;
    $out=json_decode($raw,true);
    if (!is_array($out)) throw new RuntimeException('Некорректный ответ API.');
    return $out;
}
function mr_json($data): string { return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE); }
function mr_google(array $c): string {
    $result=mr_http('https://oauth2.googleapis.com/token',['Content-Type: application/x-www-form-urlencoded'],
        http_build_query(['client_id'=>$c['client_id'],'client_secret'=>$c['client_secret'],'refresh_token'=>$c['refresh_token'],'grant_type'=>'refresh_token']));
    if (empty($result['access_token'])) throw new RuntimeException('Google OAuth: токен не получен.');
    return $result['access_token'];
}
function mr_summary(array $labels, array $values): array {
    return ['summary'=>array_combine($labels,$values),'rows'=>[],'columns'=>[]];
}
function mr_report(string $p,array $c,string $from,string $to): array {
    mr_validate($p,$c);
    if ($p==='ga4') {
        $h=['Authorization: Bearer '.mr_google($c),'Content-Type: application/json'];
        $url='https://analyticsdata.googleapis.com/v1beta/properties/'.mr_id($c['property_id']).':runReport';
        $range=['dateRanges'=>[['startDate'=>$from,'endDate'=>$to]]];
        $r=mr_http($url,$h,mr_json($range+['metrics'=>[['name'=>'sessions'],['name'=>'activeUsers'],['name'=>'screenPageViews']]]));
        $v=array_column($r['rows'][0]['metricValues']??[],'value');
        if (!$v) return mr_summary(['Сеансы','Активные пользователи','Просмотры'],[0,0,0]);
        return mr_summary(['Сеансы','Активные пользователи','Просмотры'],array_map('intval',$v));
    }
    if ($p==='gsc') {
        $h=['Authorization: Bearer '.mr_google($c),'Content-Type: application/json'];
        $r=mr_http('https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($c['site']).'/searchAnalytics/query',$h,
            mr_json(['startDate'=>$from,'endDate'=>$to,'type'=>'web']));
        $v=$r['rows'][0]??[];
        return mr_summary(['Клики из поиска','Показы','CTR, %','Средняя позиция'],[(int)($v['clicks']??0),(int)($v['impressions']??0),round(100*($v['ctr']??0),2),isset($v['position'])?round($v['position'],2):'—']);
    }
    if ($p==='ym') {
        $id=mr_id($c['counter_id']);
        if ($id!=='115223927') throw new RuntimeException('Выберите счётчик MSGR.');
        $r=mr_http('https://api-metrika.yandex.net/stat/v1/data?'.http_build_query(['ids'=>$id,'date1'=>$from,'date2'=>$to,'metrics'=>'ym:s:visits,ym:s:users,ym:s:pageviews,ym:s:goal735624512visits']), ['Authorization: OAuth '.$c['oauth_token']]);
        $v=$r['totals']??[];
        if (count($v)!==4) throw new RuntimeException('Метрика не вернула ожидаемые показатели.');
        return mr_summary(['Визиты','Посетители','Просмотры','Визиты с заявкой'],array_map('intval',$v));
    }
    if ($p==='yd') {
        if (($c['campaign_ids']??'')!=='717779131' || ($c['currency']??'')!=='EUR') throw new RuntimeException('Выберите кампанию MSGR.');
        $h=['Authorization: Bearer '.$c['oauth_token'],'Content-Type: application/json','Accept-Language: en','returnMoneyInMicros: false','skipReportHeader: true','skipReportSummary: true','processingMode: auto'];
        $report=['params'=>['SelectionCriteria'=>['DateFrom'=>$from,'DateTo'=>$to,'Filter'=>[['Field'=>'CampaignId','Operator'=>'IN','Values'=>['717779131']]]],
            'FieldNames'=>['CampaignId','CampaignName','Impressions','Clicks','Cost'],'ReportName'=>'MSGR-'.$from.'-'.$to,'ReportType'=>'CAMPAIGN_PERFORMANCE_REPORT',
            'DateRangeType'=>'CUSTOM_DATE','Format'=>'TSV','IncludeVAT'=>'YES','IncludeDiscount'=>'YES']];
        $raw=mr_http('https://api.direct.yandex.com/json/v501/reports',$h,mr_json($report),false);
        $lines=preg_split('/\r?\n/',trim($raw)); $header=explode("\t",array_shift($lines)??'');
        if ($header!==['CampaignId','CampaignName','Impressions','Clicks','Cost']) {
            $err=json_decode($raw,true); $code=$err['error']['error_code']??'';
            if (is_numeric($code)) throw new RuntimeException('API Директа: ошибка '.(int)$code.'. Проверьте одобрение заявки и доступ.');
            throw new RuntimeException('Неожиданный формат отчёта Директа.');
        }
        $rows=[];
        foreach ($lines as $line) {
            if ($line==='') continue;
            $v=explode("\t",$line);
            if (count($v)!==5 || $v[0]!=='717779131' || !is_numeric($v[2]) || !is_numeric($v[3]) || !is_numeric($v[4])) throw new RuntimeException('Отчёт содержит неожиданную кампанию или показатели.');
            $rows[]=[$v[1]?:$v[0],(int)$v[2],(int)$v[3],(float)$v[4]];
        }
        $clicks=array_sum(array_column($rows,2)); $cost=round(array_sum(array_column($rows,3)),2);
        return ['summary'=>['Показы'=>array_sum(array_column($rows,1)),'Клики'=>$clicks,'Расход с НДС (EUR)'=>$cost,
            'Средняя цена клика (EUR)'=>$clicks>0?round($cost/$clicks,2):'—'],'rows'=>$rows,
            'columns'=>['Кампания','Показы','Клики','Расход с НДС (EUR)'],
            'note'=>$rows?'Источник: API Яндекс Директа. Расход включает НДС и скидки.':'Директ не вернул строк по кампании за выбранный период.'];
    }
    $rows=[]; $currency='';
    if ($p==='gads') {
        $h=['Authorization: Bearer '.mr_google($c),'Content-Type: application/json'];
        if (!empty($c['manager_id'])) $h[]='login-customer-id: '.mr_id($c['manager_id']);
        $q="SELECT campaign.id, campaign.name, customer.currency_code, metrics.impressions, metrics.clicks, metrics.cost_micros FROM campaign WHERE campaign.id IN (".implode(',', mr_ids($c['campaign_ids'])).") AND segments.date BETWEEN '$from' AND '$to'";
        $r=mr_http('https://googleads.googleapis.com/v26/customers/'.mr_id($c['customer_id']).'/googleAds:searchStream',$h,mr_json(['query'=>$q]));
        foreach ($r as $batch) foreach ($batch['results']??[] as $v) {
            $m=$v['metrics']??[]; $currency=$v['customer']['currencyCode']??'';
            $rows[]=[(string)($v['campaign']['name']??$v['campaign']['id']??'—'),(int)($m['impressions']??0),(int)($m['clicks']??0),round((float)($m['costMicros']??0)/1000000,2)];
        }
    } elseif ($p==='meta') {
        $q=['fields'=>'campaign_id,campaign_name,impressions,clicks,spend,account_currency','level'=>'campaign','limit'=>100,
            'time_range'=>mr_json(['since'=>$from,'until'=>$to]),'filtering'=>mr_json([['field'=>'campaign.id','operator'=>'IN','value'=>mr_ids($c['campaign_ids'])]])];
        $r=mr_http('https://graph.facebook.com/'.$c['graph_version'].'/act_'.mr_id($c['account_id']).'/insights?'.http_build_query($q),['Authorization: Bearer '.$c['access_token']]);
        if (!empty($r['paging']['next'])) throw new RuntimeException('Отчёт превышает лимит строк. Уточните список кампаний.');
        foreach ($r['data']??[] as $v) { $currency=$v['account_currency']??''; $rows[]=[$v['campaign_name']??$v['campaign_id'],(int)$v['impressions'],(int)$v['clicks'],(float)$v['spend']]; }
    }
    return ['summary'=>['Показы'=>array_sum(array_column($rows,1)),'Клики'=>array_sum(array_column($rows,2)),
        'Расход ('.($currency?:'валюта кабинета').')'=>round(array_sum(array_column($rows,3)),2)],
        'rows'=>$rows,'columns'=>['Кампания','Показы','Клики','Расход '.($currency?:'')]];
}
function mr_date($v,string $fallback): string {
    return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v) && ($d=DateTimeImmutable::createFromFormat('!Y-m-d',$v)) && $d->format('Y-m-d')===$v ? $v : $fallback;
}
$today=date('Y-m-d'); $from=mr_date($_REQUEST['from']??null,date('Y-m-d',strtotime('-29 days'))); $to=mr_date($_REQUEST['to']??null,$today);
if ($from>$to || $to>$today || strtotime($to)-strtotime($from)>366*86400) { $from=date('Y-m-d',strtotime('-29 days')); $to=$today; }
$url='/admin/marketing.php?from='.rawurlencode($from).'&to='.rawurlencode($to);
$providers=mr_providers(); $storage=''; $storageError='';
try { $storage=mr_private_dir(); } catch (Throwable $x) { $storageError='Приватное хранилище недоступно. Обратитесь к администратору хостинга.'; }
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check(); require_login('admin');
    $p=(string)($_POST['provider']??''); $action=(string)($_POST['action']??'');
    try {
        if (!$storage || !isset($providers[$p])) throw new RuntimeException('Выберите доступную интеграцию.');
        $file=$storage.'/'.$p.'.json';
        $cfg=mr_provider_config($storage,$p);
        if ($action==='save') {
            foreach ($providers[$p][1] as $key=>$label) {
                $v=$_POST['fields'][$key]??'';
                if (is_string($v) && trim($v)!=='') $cfg[$key]=trim(substr($v,0,4096));
            }
            mr_validate($p,$cfg); mr_write($file,$cfg);
            audit('marketing.configure',$p); flash('Настройки сохранены. Обновите отчёт для проверки доступа.');
        } elseif ($action==='refresh') {
            if (!$cfg) throw new RuntimeException('Доступ к API ещё не настроен.');
            $cache=$storage.'/report-'.$p.'-'.hash('sha256',$from.'|'.$to.'|'.mr_json($cfg)).'.json';
            if (is_file($cache) && filemtime($cache)>time()-60) throw new RuntimeException('Отчёт обновлён менее минуты назад.');
            $report=mr_report($p,$cfg,$from,$to); $report['updated']=date('Y-m-d H:i:s');
            mr_write($cache,$report); audit('marketing.report',$p); flash('Отчёт обновлён.');
        }
    } catch (RuntimeException $x) { flash($x->getMessage(),'bad'); }
    catch (Throwable $x) { flash('Не удалось выполнить операцию. Проверьте настройки и попробуйте снова.','bad'); }
    redirect($url);
}
$st=db()->prepare("SELECT COUNT(*) n, SUM(status IN ('qualified','booked','client')) q, SUM(status IN ('booked','client')) b, SUM(status='client') c FROM leads WHERE status!='spam' AND created_at BETWEEN ? AND ?");
$args=[$from.' 00:00:00',$to.' 23:59:59']; $st->execute($args); $crm=$st->fetch();
$st=db()->prepare("SELECT COALESCE(NULLIF(utm_source,''),'direct') src, COALESCE(NULLIF(utm_campaign,''),'—') campaign, COUNT(*) n, SUM(status IN ('qualified','booked','client')) q, SUM(status IN ('booked','client')) b, SUM(status='client') c FROM leads WHERE status!='spam' AND created_at BETWEEN ? AND ? GROUP BY src,campaign ORDER BY n DESC"); $st->execute($args); $attribution=$st->fetchAll();
page_start('Маркетинг и аналитика');
?>
<h1>Маркетинг и аналитика</h1>
<p class="muted">CRM, источники заявок и отчёты рекламных платформ. Данные разных счётчиков не суммируются; расходы показаны в валюте каждого кабинета.</p>
<form class="card filters" method="get" action="/admin/marketing.php">
<label>С <input type="date" name="from" value="<?=e($from)?>"></label>
<label>По <input type="date" name="to" value="<?=e($to)?>"></label>
<button class="btn btn--primary">Показать</button>
</form>
<div class="card"><h2>Воронка заявок</h2>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:16px">
<?php foreach (['n'=>'Заявки','q'=>'Квалифицировано','b'=>'Консультации','c'=>'Клиенты'] as $k=>$label): ?>
<div><p class="muted"><?=e($label)?></p><h2><?= (int)$crm[$k] ?></h2></div>
<?php endforeach; ?>
</div><p class="muted">Текущий статус заявок, поступивших за выбранный период. Оплаты и фактическую выручку CRM пока не хранит.</p>
</div>
<div class="card" style="overflow:auto"><h2>Заявки по источникам и кампаниям</h2><table>
<thead><tr><th>Источник</th><th>Кампания (UTM)</th><th>Заявки</th><th>Квалифицировано</th><th>Консультации</th><th>Клиенты</th></tr></thead><tbody>
<?php foreach($attribution as $r): ?><tr><td><?=e($r['src'])?></td><td><?=e($r['campaign'])?></td><td><?= (int)$r['n']?></td><td><?= (int)$r['q']?></td><td><?= (int)$r['b']?></td><td><?= (int)$r['c']?></td></tr><?php endforeach; ?>
<?php if (!$attribution): ?><tr><td colspan="6">Нет заявок за период.</td></tr><?php endif; ?></tbody></table>
</div>
<h2>Отчёты платформ</h2>
<?php if ($storageError): ?><p class="flash flash--warn"><?=e($storageError)?></p><?php endif; ?>
<?php foreach($providers as $p=>[$label,$fields]):
    $cfg=mr_provider_config($storage,$p);
    $cache=$cfg && $storage ? mr_read($storage.'/report-'.$p.'-'.hash('sha256',$from.'|'.$to.'|'.mr_json($cfg)).'.json') : [];
?>
<section class="card" style="overflow:auto"><h3><?=e($label)?></h3>
<?php if ($p==='yd'): ?><p class="muted">Кампания MSGR №717779131. API Директа используется только для получения отчётов; расходы с НДС в валюте кабинета. Цели и заявки отдельно в Метрике и CRM.</p><?php endif; ?>
<?php if (!$cfg): ?><p class="muted">Не подключён API отчётов.</p>
<?php elseif (!$cache): ?><p class="muted">Доступ настроен, но отчёт ещё не получен за этот период.</p>
<?php else: ?><p class="muted">Обновлено: <?=e($cache['updated']??'—')?>. Возможна задержка данных платформы.</p>
<?php if (!empty($cache['note'])): ?><p class="muted"><?=e($cache['note'])?></p><?php endif; ?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px">
<?php foreach($cache['summary']??[] as $k=>$v): ?><div><p class="muted"><?=e($k)?></p><h2><?=e($v)?></h2></div><?php endforeach; ?></div>
<?php if(!empty($cache['rows'])): ?><table><thead><tr><?php foreach($cache['columns'] as $col): ?><th><?=e($col)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($cache['rows'] as $r): ?><tr><?php foreach($r as $v): ?><td><?=e($v)?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table><?php endif; ?>
<?php endif; ?>
<?php if ($isAdmin && $storage): ?>
<?php if ($cfg): ?><form method="post" action="<?=e($url)?>"><?=csrf_field()?><input type="hidden" name="provider" value="<?=e($p)?>"><input type="hidden" name="action" value="refresh"><button class="btn">Обновить отчёт</button></form><?php endif; ?>
<details><summary>Настроить доступ к API</summary>
<p class="muted">Ключи хранятся на сервере вне public_html и не отображаются. Пустое поле оставляет прежнее значение. Используйте только доступ к проекту MSGR.</p>
<form method="post" autocomplete="off" action="<?=e($url)?>"><?=csrf_field()?><input type="hidden" name="provider" value="<?=e($p)?>"><input type="hidden" name="action" value="save">
<?php foreach($fields as $key=>$field):
    $secret=in_array($key,['client_secret','refresh_token','developer_token','oauth_token','access_token'],true);
    $default= $secret ? '' : ($cfg[$key]??($p==='ym'&&$key==='counter_id'?'115223927':($p==='yd'&&$key==='campaign_ids'?'717779131':($p==='yd'&&$key==='currency'?'EUR':''))));
?>
<label><?=e($field)?><input type="<?=$secret?'password':'text'?>" autocomplete="off" name="fields[<?=e($key)?>]" value="<?=e($default)?>" placeholder="<?=$secret && !empty($cfg[$key])?'Сохранено — не отображается':''?>"></label>
<?php endforeach; ?><button class="btn btn--primary">Сохранить доступ</button></form></details>
<?php endif; ?></section>
<?php endforeach; ?>
<p class="muted">Отчёты обновляются по запросу администратора. Эти действия не запускают рекламу и не изменяют бюджеты. Расчёт ROAS возможен после внедрения учёта фактических оплат.</p>
<?php page_end(); ?>
