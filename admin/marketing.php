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
        'meta'=>['Meta Ads', ['account_id'=>'ID рекламного аккаунта (без act_)','campaign_ids'=>'ID кампаний MSGR через запятую (необязательно; пусто — весь аккаунт MSGR)','graph_version'=>'Версия Graph API (например v27.0)','access_token'=>'Access token (ads_read)']],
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
        if ((in_array($k, ['manager_id','client_login'], true) || ($p==='meta' && $k==='campaign_ids')) && empty($cfg[$k])) continue;
        if (empty($cfg[$k])) throw new RuntimeException('Заполните все обязательные поля.');
        if (preg_match('/[\r\n\x00]/', $cfg[$k])) throw new RuntimeException('Некорректное значение.');
    }
    foreach (['property_id','counter_id','customer_id','manager_id','account_id'] as $k) if (!empty($cfg[$k])) mr_id($cfg[$k]);
    if ($p==='meta' && ($cfg['account_id']??'')!=='1887148669098993') throw new RuntimeException('Выберите рекламный аккаунт MSGR.');
    if (isset($cfg['campaign_ids']) && ($p!=='meta' || $cfg['campaign_ids']!=='')) mr_ids($cfg['campaign_ids']);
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
    $raw = curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
    $errno=curl_errno($ch); curl_close($ch);
    if ($raw===false || $status===0) {
        // Use the standard cURL description, not curl_error(): the latter can contain URLs or credentials.
        $desc=function_exists('curl_strerror') ? curl_strerror($errno) : 'Transport error';
        throw new RuntimeException('Нет HTTP-ответа (HTTP '.$status.', cURL '.$errno.': '.$desc.', '.gmdate('Y-m-d H:i:s').' UTC).');
    }
    if ($status===201 || $status===202) throw new RuntimeException('Отчёт ещё формируется. Повторите позже.');
    if ($raw===false || $status<200 || $status>=300) {
        $reason='';
        if (strpos($url,'https://googleads.googleapis.com/')===0) {
            $err=json_decode($raw,true); $codes=[];
            foreach ($err['error']['details']??[] as $detail) foreach ($detail['errors']??[] as $item) foreach ($item['errorCode']??[] as $code) {
                if (is_string($code) && preg_match('/^[A-Z0-9_]{1,80}$/D',$code)) $codes[]=$code;
            }
            if ($codes) $reason=': '.implode(', ',array_slice(array_unique($codes),0,3));
        }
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
            'time_range'=>mr_json(['since'=>$from,'until'=>$to])];
        if (!empty($c['campaign_ids'])) $q['filtering']=mr_json([['field'=>'campaign.id','operator'=>'IN','value'=>mr_ids($c['campaign_ids'])]]);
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
$tab=(string)($_GET['tab']??'overview');
if (!in_array($tab,['overview','traffic','ads','billing','settings'],true) || ($tab==='billing' && !$isAdmin)) $tab='overview';
$periodUrl='/admin/marketing.php?from='.rawurlencode($from).'&to='.rawurlencode($to);
$url=$periodUrl.'&tab='.$tab;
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

/* Presentation only: use the same period, CRM status cohorts and cached reports. */
function mr_num($n, int $decimals=0): string {
    return is_numeric($n) ? number_format((float)$n,$decimals,',',' ') : '—';
}
function mr_rate($a,$b): string {
    return (float)$b>0 ? mr_num(100*(float)$a/(float)$b,1).'%' : '—';
}
function mr_metric(array $s,string $key) {
    return isset($s[$key]) && is_numeric($s[$key]) ? $s[$key] : null;
}
function mr_spend(array $s): array {
    foreach ($s as $key=>$v) {
        if (strpos($key,'Расход')===0 && is_numeric($v)) {
            preg_match('/\(([A-Z]{3})\)/',$key,$match);
            return [(float)$v,$match[1]??''];
        }
    }
    return [null,''];
}
function mr_money($v,string $currency): string {
    return $v===null ? '—' : mr_num($v,2).($currency!==''?' '.$currency:'');
}
function mr_width($v,$max): string {
    return (string)round($max>0?min(100,max(0,100*$v/$max)):0,2).'%';
}
$reports=[]; $connected=0; $available=0;
foreach($providers as $p=>[$label,$fields]) {
    $cfg=mr_provider_config($storage,$p);
    $cache=$cfg && $storage ? mr_read($storage.'/report-'.$p.'-'.hash('sha256',$from.'|'.$to.'|'.mr_json($cfg)).'.json') : [];
    $reports[$p]=['cfg'=>$cfg,'cache'=>$cache];
    if($cfg) $connected++;
    if(isset($cache['summary'])) $available++;
}
$crm=$crm?:[];
$total=(int)($crm['n']??0);
$clients=(int)($crm['c']??0);
$st=db()->prepare("SELECT DATE(created_at) day, COUNT(*) n FROM leads WHERE status!='spam' AND created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY day");
$st->execute($args);
$daily=array_column($st->fetchAll(),'n','day');
$dates=[]; $values=[]; $lastDates=[];
$start=new DateTimeImmutable($from);
$end=new DateTimeImmutable($to);
$days=(int)$start->diff($end)->days+1;
$step=max(1,(int)ceil($days/30));
for($i=0;$i<$days;$i++){
    $date=$start->modify('+'.$i.' days')->format('Y-m-d');
    $b=(int)floor($i/$step);
    if(!isset($values[$b])) { $dates[$b]=$date; $values[$b]=0; }
    $values[$b]+=(int)($daily[$date]??0);
    $lastDates[$b]=$date;
}
$peak=max(1,max($values));
$sources=[];
foreach($attribution as $r) {
    $src=(string)$r['src'];
    if(!isset($sources[$src])) $sources[$src]=['n'=>0,'c'=>0];
    $sources[$src]['n']+=(int)$r['n'];
    $sources[$src]['c']+=(int)$r['c'];
}
uasort($sources,static function($a,$b){return $b['n']<=>$a['n'];});
$top=array_slice($sources,0,6,true);
$rest=array_slice($sources,6,null,true);
$restTotal=array_sum(array_column($rest,'n'));
$paid=['gads','yd','meta'];
$maxClicks=1;
foreach($paid as $p) $maxClicks=max($maxClicks,(float)($reports[$p]['cache']['summary']['Клики']??0));
$ym=$reports['ym']['cache']['summary']??[];
$ga=$reports['ga4']['cache']['summary']??[];
$search=$reports['gsc']['cache']['summary']??[];
$visits=mr_metric($ym,'Визиты'); $visitLabel='Визиты · Яндекс Метрика';
if($visits===null){$visits=mr_metric($ga,'Сеансы');$visitLabel='Сеансы · Google Analytics';}
// Load the existing site-settings editor only on its tab. Keep validation,
 // publishing, draft recovery, history and role rules in admin/index.php.
 $trackingCol=null; $trackingData=null; $trackingSha=''; $trackingError='';
 if ($tab==='settings') {
     $trackingCol=content_collections()['settings'];
     if (!gh_ready()) $trackingError='setup';
     else {
         try { [$trackingData,$trackingSha]=gh_read_json($trackingCol['file']); }
         catch (Throwable $ex) { $trackingError=$ex->getMessage(); }
     }
     if ($trackingData!==null && !empty($_GET['draft']) && isset($_SESSION['draft']['settings'])) $trackingData=$_SESSION['draft']['settings'];
 }
 page_start('Маркетинг и аналитика');
?>
<style>
.mr{--mr-blue:#256b9d;--mr-green:#16805f;--mr-light:#eef4f9;--mr-slate:#64748b;font-variant-numeric:tabular-nums}
.mr *{box-sizing:border-box}.mr h1{font-size:clamp(23px,3vw,32px);letter-spacing:-.035em;margin:0 0 6px}.mr h2{font-size:17px;margin:0 0 5px}.mr h3{margin:0;font-size:15px}.mr p{margin:0}.mr .mr-sub{color:var(--muted);font-size:13px;line-height:1.55}.mr .mr-section{margin:28px 0 12px;scroll-margin-top:78px}.mr .mr-section h2{font-size:20px;letter-spacing:-.02em}
.mr .mr-card{border:1px solid #dfe7ef;border-radius:14px;background:#fff;padding:19px;min-width:0;box-shadow:0 2px 6px rgba(19,41,75,.035)}
.mr .mr-header{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:18px}.mr .mr-period{background:#e8eff6;color:#315273;border-radius:9px;padding:8px 12px;font-size:12px;font-weight:650}
.mr .mr-filter{display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap;margin-bottom:16px;padding:13px 15px}.mr .mr-filter label{margin:0;min-width:130px;flex:0 1 152px;font-size:12px}.mr .mr-filter input{margin-top:4px;min-height:37px;padding:7px}.mr .mr-filter .btn{min-height:37px}.mr .mr-presets{display:flex;gap:5px;flex-wrap:wrap;margin-right:auto;align-self:center}.mr .mr-presets a{color:var(--ink2);text-decoration:none;padding:7px 10px;border:1px solid var(--line);border-radius:8px;font-size:12px;font-weight:600;white-space:nowrap}.mr .mr-presets a[aria-current]{background:var(--navy);color:white;border-color:var(--navy)}
.mr .mr-nav{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 18px}.mr .mr-nav a{color:#315273;text-decoration:none;font-size:13px;font-weight:600;padding:6px 9px;border-radius:7px;background:#e8f0f7}.mr .mr-nav a:hover{text-decoration:underline}.mr .mr-nav a[aria-current="page"]{background:var(--navy);color:#fff}.mr .mr-settings-editor{margin-top:14px}.mr .mr-settings-editor [data-editor]>.obj>.field{margin-bottom:14px}
.mr .mr-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.mr .mr-kpi{padding:16px;min-height:128px}.mr .mr-kpi strong{display:block;color:var(--navy);font-size:clamp(23px,2.7vw,32px);font-weight:750;line-height:1.25;margin:9px 0;letter-spacing:-.03em;overflow-wrap:anywhere}.mr .mr-kpi .mr-label{font-size:13px;font-weight:650;color:#415671}.mr .mr-kpi.mr-primary{background:var(--navy);color:white;border-color:var(--navy)}.mr .mr-primary strong{color:white}.mr .mr-primary .mr-label,.mr .mr-primary .mr-sub{color:#d0dfec}
.mr .mr-grid{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:14px;margin-top:14px}.mr .mr-grid>*{min-width:0}.mr .mr-cardhead{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:20px}.mr .mr-chip{display:inline-flex;align-items:center;gap:5px;flex-shrink:0;font-size:11px;line-height:1.3;font-weight:650;color:#315273;background:#eaf1f7;border-radius:100px;padding:5px 9px}.mr .mr-chip:before{content:"";width:6px;height:6px;background:currentColor;border-radius:50%}.mr .mr-chip.ok{background:#e4f5ee;color:#17694e}.mr .mr-chip.wait{background:#fff3dc;color:#875600}.mr .mr-chip.off{background:#f0f2f5;color:#596777}
.mr .mr-chart{display:flex;gap:7px;align-items:stretch;min-height:172px;padding-top:5px}.mr .mr-axis{display:flex;flex-direction:column;justify-content:space-between;font-size:11px;color:var(--muted);padding-bottom:23px;text-align:right}.mr .mr-plot{flex:1;display:grid;grid-template-columns:repeat(var(--mr-bars),minmax(0,1fr));gap:clamp(2px,.5vw,7px);align-items:end;min-width:0;position:relative;background:repeating-linear-gradient(to top,transparent 0,transparent calc(25% - 1px),#e6edf3 25%);background-size:100% calc(100% - 24px);background-repeat:no-repeat}.mr .mr-col{display:flex;flex-direction:column;justify-content:flex-end;align-items:stretch;min-width:0;height:100%;position:relative}.mr .mr-barspace{height:148px;display:flex;align-items:flex-end;justify-content:center}.mr .mr-bar{width:85%;max-width:34px;background:#3978a8;border-radius:4px 4px 0 0;min-height:0}.mr .mr-bar:hover,.mr .mr-col:focus-within .mr-bar{background:var(--navy)}.mr .mr-tick{font-size:10px;color:var(--muted);height:24px;padding-top:5px;text-align:center;white-space:nowrap}.mr .mr-empty{background:#f3f6f9;padding:14px;border-radius:9px;color:#586b83;font-size:13px;text-align:center;margin-top:10px}
.mr .mr-funnel{display:grid;gap:13px}.mr .mr-funnelrow{display:grid;grid-template-columns:1fr auto;gap:5px;align-items:center}.mr .mr-funnelrow b{font-size:14px;color:var(--navy)}.mr .mr-funnelrow span{font-size:13px}.mr .mr-funnelrow .mr-track{grid-column:1/-1}.mr .mr-track{height:9px;background:#eef2f6;border-radius:6px;overflow:hidden}.mr .mr-track i{height:100%;display:block;background:var(--mr-blue);border-radius:6px}.mr .mr-funnelrow:last-child .mr-track i{background:var(--mr-green)}.mr .mr-foot{margin-top:13px!important;font-size:12px;color:var(--muted)}
.mr .mr-tablewrap{overflow:auto;max-width:100%;margin-top:13px}.mr .mr-table{width:100%;border-collapse:collapse;font-size:13px;min-width:510px}.mr .mr-table th{text-align:left;font-weight:600;background:#f3f6f9;color:#64748b;padding:10px 11px;font-size:12px;white-space:nowrap}.mr .mr-table td{padding:11px;border-bottom:1px solid #e8edf2;vertical-align:middle}.mr .mr-table tr:last-child td{border-bottom:0}.mr .mr-table .mr-right{text-align:right;white-space:nowrap}.mr .mr-table td:first-child{color:var(--navy);font-weight:600;overflow-wrap:anywhere}.mr .mr-table td:nth-child(2){overflow-wrap:anywhere}
.mr .mr-sources{display:grid;gap:13px}.mr .mr-source{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:5px;font-size:13px;align-items:center}.mr .mr-source b{overflow-wrap:anywhere;color:var(--navy)}.mr .mr-source .mr-track{grid-column:1/-1}.mr .mr-source .mr-track i{background:#3978a8}.mr .mr-source span{white-space:nowrap}
.mr .mr-channel{border-top:1px solid var(--line);padding:11px 0;display:grid;grid-template-columns:minmax(0,1fr) auto;gap:6px;align-items:center}.mr .mr-channel:first-of-type{border-top:0}.mr .mr-channel b{color:var(--navy);font-size:13px}.mr .mr-channel .mr-track{grid-column:1/-1}.mr .mr-channel .mr-track i{background:#3978a8}.mr .mr-channel .mr-note{grid-column:1/-1;font-size:12px;color:var(--muted)}
.mr .mr-reportgrid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.mr .mr-report{display:flex;flex-direction:column;gap:12px}.mr .mr-report .mr-cardhead{margin:0;align-items:center;flex-wrap:wrap}.mr .mr-metricgrid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.mr .mr-metric{background:#f3f6f9;padding:11px;border-radius:8px;min-width:0}.mr .mr-metric span{font-size:12px;color:#52657e;display:block}.mr .mr-metric b{font-size:20px;display:block;overflow-wrap:anywhere;color:var(--navy);margin-top:5px}.mr .mr-report form{margin:0}.mr .mr-report .btn{font-size:13px;min-height:34px}.mr .mr-detail{border-top:1px solid #e8edf2;padding-top:11px;margin-top:7px}.mr .mr-detail summary{cursor:pointer;font-size:13px;font-weight:650;color:#315273}.mr .mr-detail[open] summary{margin-bottom:10px}.mr .mr-detail form{margin-top:12px}.mr .mr-report .mr-foot{margin-top:auto!important}
.mr .mr-statusline{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px}.mr .mr-statusline .mr-chip:before{display:none}.mr .mr-note{font-size:12px;color:var(--muted)}.mr .mr-legend{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:12px}
@media(min-width:1450px){.main:has(.mr){max-width:1500px}}@media(max-width:1150px){.mr .mr-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.mr .mr-grid{grid-template-columns:1fr}}@media(max-width:650px){.mr .mr-card{padding:14px}.mr .mr-kpis{gap:8px}.mr .mr-kpi{min-height:112px}.mr .mr-reportgrid{grid-template-columns:1fr}.mr .mr-filter label{flex:1 1 130px;min-width:0}.mr .mr-presets{flex:1 0 100%}.mr .mr-filter .btn{width:100%}.mr .mr-chart{gap:4px}.mr .mr-tick{font-size:9px}.mr .mr-cardhead{flex-wrap:wrap}}
@media print{.top,.side,.mr-filter,.mr-nav,.mr-detail,.mr-report form{display:none!important}.main{max-width:none;padding:0}.mr-card{break-inside:avoid}.mr .mr-grid{grid-template-columns:1fr 1fr}.mr .mr-kpis{grid-template-columns:repeat(4,1fr)}}
.mr .mr-billinggrid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.mr .mr-billingcard{display:flex;flex-direction:column;gap:14px}
.mr .mr-billingcard .mr-cardhead{margin:0;align-items:center}
.mr .mr-billingcard .mr-billingbutton{display:block;width:100%;text-align:center;margin-top:auto;text-decoration:none}
.mr .mr-billingcard .mr-billingid{font-size:12px;overflow-wrap:anywhere;color:var(--muted)}
.mr .mr-billingcard .mr-metric b{font-size:25px}
.mr .mr-billingnotice{margin:14px 0;border-left:3px solid #d59a38}
@media(max-width:1050px){.mr .mr-billinggrid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:650px){.mr .mr-billinggrid{grid-template-columns:1fr}}
@media print{.mr .mr-billingbutton{display:none!important}}
</style>
<div class="mr">
<header class="mr-header"><div><h1>Маркетинг и аналитика</h1><p class="mr-sub">Путь от посещения сайта до клиента и эффективность рекламных каналов.</p></div><div class="mr-period"><?=e($start->format('d.m.Y'))?> — <?=e($end->format('d.m.Y'))?></div></header>
<form class="mr-card mr-filter" method="get" action="/admin/marketing.php"><input type="hidden" name="tab" value="<?=e($tab)?>">
<div class="mr-presets" aria-label="Быстрый выбор периода">
<?php foreach([7,30,90,365] as $n): $f=date('Y-m-d',strtotime('-'.($n-1).' days')); ?>
<a href="/admin/marketing.php?from=<?=e($f)?>&amp;to=<?=e($today)?>&amp;tab=<?=e($tab)?>" <?=($from===$f && $to===$today)?'aria-current="true"':''?>><?=$n?> дн.</a>
<?php endforeach; ?>
</div>
<label>С <input type="date" name="from" value="<?=e($from)?>" max="<?=e($today)?>" required></label>
<label>По <input type="date" name="to" value="<?=e($to)?>" max="<?=e($today)?>" required></label>
<button class="btn btn--primary">Применить</button>
</form>
<nav class="mr-nav" aria-label="Разделы маркетинга">
<?php foreach(array_merge(['overview'=>'Обзор','traffic'=>'Источники','ads'=>'Реклама'],$isAdmin?['billing'=>'Оплата']:[],['settings'=>'Настройки и интеграции']) as $t=>$label): ?>
<a href="<?=e($periodUrl.'&tab='.$t)?>" <?=$tab===$t?'aria-current="page"':''?>><?=e($label)?></a>
<?php endforeach; ?>
</nav>
<?php if($tab==='overview'): ?>
<section id="mr-overview" class="mr-section"><h2>Обзор результатов</h2><p class="mr-sub">Главные показатели за выбранный период.</p></section>
<div class="mr-kpis">
<div class="mr-card mr-kpi mr-primary"><span class="mr-label">Заявки из CRM</span><strong><?=mr_num($total)?></strong><p class="mr-sub">Без спама, все источники</p></div>
<div class="mr-card mr-kpi"><span class="mr-label">Клиенты</span><strong><?=mr_num($clients)?></strong><p class="mr-sub">Текущий статус «Клиент»</p></div>
<div class="mr-card mr-kpi"><span class="mr-label">Конверсия в клиента</span><strong><?=mr_rate($clients,$total)?></strong><p class="mr-sub">Клиенты / заявки</p></div>
<div class="mr-card mr-kpi"><span class="mr-label"><?=e($visitLabel)?></span><strong><?=mr_num($visits)?></strong><p class="mr-sub"><?=$visits===null?'Нужен отчёт за этот период':'Один счётчик, без дублирования'?></p></div>
</div>
<div class="mr-grid">
<section class="mr-card"><div class="mr-cardhead"><div><h2>Динамика заявок</h2><p class="mr-sub"><?=$step===1?'По дням':'Интервалы до '.$step.' дней'?> · CRM</p></div><span class="mr-chip"><?=mr_num($total)?> всего</span></div>
<?php if($total>0): ?>
<div class="mr-chart" role="img" aria-label="График количества заявок; точные значения в таблице ниже">
<div class="mr-axis"><span><?=mr_num($peak)?></span><span><?=mr_num($peak/2,($peak%2)?1:0)?></span><span>0</span></div>
<div class="mr-plot" style="--mr-bars:<?=count($values)?>">
<?php foreach($values as $i=>$v): $dateLabel=date('d.m',strtotime($dates[$i])); ?>
<div class="mr-col" title="<?=e($dates[$i].($lastDates[$i]!==$dates[$i]?' — '.$lastDates[$i]:'').': '.$v)?>"><div class="mr-barspace"><div class="mr-bar" style="height:<?=mr_width($v,$peak)?>"></div></div><span class="mr-tick"><?=$i%max(1,(int)ceil(count($values)/5))===0?e($dateLabel):'&nbsp;'?></span></div>
<?php endforeach; ?>
</div></div>
<?php else: ?><div class="mr-empty">За выбранный период заявок нет.</div><?php endif; ?>
<details class="mr-detail"><summary>Значения графика</summary><div class="mr-tablewrap"><table class="mr-table" style="min-width:220px"><thead><tr><th>Дата / интервал</th><th class="mr-right">Заявки</th></tr></thead><tbody><?php foreach($values as $i=>$v): ?><tr><td><?=e(date('d.m.Y',strtotime($dates[$i])).($dates[$i]!==$lastDates[$i]?' — '.date('d.m.Y',strtotime($lastDates[$i])):''))?></td><td class="mr-right"><?=mr_num($v)?></td></tr><?php endforeach; ?></tbody></table></div></details>
</section>
<section class="mr-card"><div class="mr-cardhead"><div><h2>Воронка заявок</h2><p class="mr-sub">Текущие этапы заявок, поступивших за период</p></div></div>
<div class="mr-funnel">
<?php foreach(['n'=>'Все заявки','q'=>'Квалифицированы','b'=>'Консультации / клиенты','c'=>'Клиенты'] as $k=>$label): $v=(int)($crm[$k]??0); ?>
<div class="mr-funnelrow"><span><?=e($label)?></span><b><?=mr_num($v)?> · <?=mr_rate($v,$total)?></b><div class="mr-track" aria-hidden="true"><i style="width:<?=mr_width($v,$total)?>"></i></div></div>
<?php endforeach; ?>
</div><p class="mr-foot">Этапы вложены: клиент входит в предыдущие этапы. Это не число событий или оплат.</p></section>
</div>
<?php elseif($tab==='traffic'): ?>
<section class="mr-section" id="mr-traffic"><h2>Откуда приходят клиенты</h2><p class="mr-sub">Источники определяются по UTM-меткам в CRM. Отсутствие метки не означает органический поиск.</p></section>
<div class="mr-grid">
<section class="mr-card"><div class="mr-cardhead"><div><h2>Заявки по источникам</h2><p class="mr-sub">Доля всех заявок</p></div></div>
<div class="mr-sources">
<?php foreach($top as $src=>$v): ?><div class="mr-source"><b><?=e($src==='direct'?'Без UTM-источника / direct':$src)?></b><span><?=mr_num($v['n'])?> · <?=mr_rate($v['n'],$total)?></span><div class="mr-track" aria-hidden="true"><i style="width:<?=mr_width($v['n'],$total)?>"></i></div></div><?php endforeach; ?>
<?php if($restTotal): ?><div class="mr-source"><b>Остальные источники</b><span><?=mr_num($restTotal)?> · <?=mr_rate($restTotal,$total)?></span><div class="mr-track" aria-hidden="true"><i style="width:<?=mr_width($restTotal,$total)?>"></i></div></div><?php endif; ?>
<?php if(!$sources): ?><div class="mr-empty">Нет данных об источниках за этот период.</div><?php endif; ?>
</div></section>
<section class="mr-card"><div class="mr-cardhead"><div><h2>Трафик сайта и поиск</h2><p class="mr-sub">Метрика / Analytics / Search Console</p></div></div>
<div class="mr-metricgrid">
<?php foreach([['Посетители · Метрика',mr_metric($ym,'Посетители')],['Визиты с заявкой · Метрика',mr_metric($ym,'Визиты с заявкой')],['Активные пользователи · GA4',mr_metric($ga,'Активные пользователи')],['Клики из поиска · GSC',mr_metric($search,'Клики из поиска')]] as [$label,$v]): ?><div class="mr-metric"><span><?=e($label)?></span><b><?=mr_num($v)?></b></div><?php endforeach; ?>
</div><p class="mr-foot">Данные разных счётчиков не складываются. «Визиты с заявкой» не равны числу заявок CRM. Прочерк — отчёт отсутствует.</p></section>
</div>
<section class="mr-card" style="margin-top:14px"><h2>Источники и кампании CRM</h2><p class="mr-sub">Все источники с разбивкой по UTM-кампаниям и переходом в клиента.</p>
<div class="mr-tablewrap"><table class="mr-table"><thead><tr><th>Источник</th><th>Кампания (UTM)</th><th class="mr-right">Заявки</th><th class="mr-right">Квалиф.</th><th class="mr-right">Консульт.</th><th class="mr-right">Клиенты</th><th class="mr-right">Конверсия</th></tr></thead><tbody>
<?php foreach($attribution as $r): ?><tr><td><?=e($r['src']==='direct'?'Без UTM / direct':$r['src'])?></td><td><?=e($r['campaign'])?></td><?php foreach(['n','q','b','c'] as $k): ?><td class="mr-right"><?=mr_num($r[$k])?></td><?php endforeach; ?><td class="mr-right"><?=mr_rate($r['c'],$r['n'])?></td></tr><?php endforeach; ?>
<?php if(!$attribution): ?><tr><td colspan="7">Нет заявок за период.</td></tr><?php endif; ?></tbody></table></div></section>
<?php elseif($tab==='ads'): ?>
<section class="mr-section" id="mr-ads"><div class="mr-cardhead" style="margin-bottom:0;align-items:center"><div><h2>Эффективность рекламы</h2><p class="mr-sub">Показы, клики и расходы по кабинетам. Расходы не складываются между разными валютами и правилами учёта.</p></div><?php if($isAdmin): ?><a class="btn btn--primary" href="<?=e($periodUrl.'&tab=billing')?>">Оплата рекламы →</a><?php endif; ?></div></section>
<div class="mr-grid">
<section class="mr-card"><div class="mr-cardhead"><div><h2>Клики по платформам</h2><p class="mr-sub">Только доступные отчёты</p></div></div>
<?php foreach($paid as $p): $s=$reports[$p]['cache']['summary']??[]; $clicks=mr_metric($s,'Клики'); ?><div class="mr-channel"><b><?=e($providers[$p][0])?></b><span><?=mr_num($clicks)?></span><?php if($clicks!==null): ?><div class="mr-track" aria-hidden="true"><i style="width:<?=mr_width($clicks,$maxClicks)?>"></i></div><?php else: ?><span class="mr-note"><?=$reports[$p]['cfg']?'Отчёт ещё не получен':'Не подключено'?></span><?php endif; ?></div><?php endforeach; ?>
</section>
<section class="mr-card"><div class="mr-cardhead"><div><h2>Стоимость рекламы</h2><p class="mr-sub">Расход и средняя стоимость клика</p></div></div>
<?php foreach($paid as $p): $s=$reports[$p]['cache']['summary']??[]; [$spend,$currency]=mr_spend($s); $clicks=mr_metric($s,'Клики'); ?><div class="mr-channel"><b><?=e($providers[$p][0])?></b><strong><?=e(mr_money($spend,$currency))?></strong><span class="mr-note">Цена клика: <?=e(mr_money($spend!==null && $clicks>0?$spend/$clicks:null,$currency))?><?=$p==='yd'?' · расход с НДС и скидками':''?><?=$spend!==null && !$currency?' · валюта кабинета':''?></span></div><?php endforeach; ?>
</section>
</div>
<section class="mr-card" style="margin-top:14px"><h2>Сравнение рекламных кампаний</h2><p class="mr-sub">CTR — доля кликов от показов. CPC — средняя стоимость клика. Заявки и клиенты показаны отдельно по UTM, без предположений о принадлежности кампании.</p>
<div class="mr-tablewrap"><table class="mr-table"><thead><tr><th>Платформа</th><th>Кампания</th><th class="mr-right">Показы</th><th class="mr-right">Клики</th><th class="mr-right">CTR</th><th class="mr-right">Расход</th><th class="mr-right">CPC</th></tr></thead><tbody>
<?php $campaignCount=0; foreach($paid as $p): $cache=$reports[$p]['cache']; [, $currency]=mr_spend($cache['summary']??[]); foreach($cache['rows']??[] as $r): $campaignCount++; ?>
<tr><td><?=e($providers[$p][0])?></td><td><?=e($r[0])?></td><td class="mr-right"><?=mr_num($r[1])?></td><td class="mr-right"><?=mr_num($r[2])?></td><td class="mr-right"><?=mr_rate($r[2],$r[1])?></td><td class="mr-right"><?=e(mr_money($r[3],$currency))?></td><td class="mr-right"><?=e(mr_money($r[2]>0?$r[3]/$r[2]:null,$currency))?></td></tr>
<?php endforeach; endforeach; if(!$campaignCount): ?><tr><td colspan="7">Нет строк рекламных кампаний за период. Проверьте подключения ниже.</td></tr><?php endif; ?></tbody></table></div><p class="mr-foot">CPL и ROAS не рассчитываются без надёжной атрибуции расходов к заявкам и учёта фактических оплат.</p><p class="mr-foot"><a href="<?=e($periodUrl.'&tab=settings#mr-services')?>">Обновить отчёты и проверить подключения →</a></p></section>
<?php elseif($tab==='billing' && $isAdmin): ?>
<section class="mr-section"><h2>Оплата рекламы</h2><p class="mr-sub">Откройте платёжный кабинет нужной платформы, проверьте остаток или задолженность и оплатите напрямую.</p></section>
<?php
$billingCards=[
    'gads'=>['Google Ads','Кабинет: '.($reports['gads']['cfg']['customer_id']??'выберите аккаунт MSGR'),'https://ads.google.com/aw/billing/summary','Перейти к оплате','Выберите аккаунт MSGR по номеру выше. В разделе «Оплата» проверьте задолженность, способы оплаты и статус аккаунта.'],
    'yd'=>['Яндекс Директ','Логин: mystudygr','https://direct.yandex.ru/dna/grid/campaigns?ulogin=mystudygr','Пополнить счёт в Директе','Нажмите «Пополнить» под логином. Общий счёт может обслуживать и другие кампании; проверьте назначение средств.'],
    'meta'=>['Meta Ads','Рекламный аккаунт MSGR: 1887148669098993','https://business.facebook.com/latest/billing_hub/accounts/?asset_id=120253334900900627&business_id=1451824012382462&payment_account_id=1887148669098993&nav_ref=billing_hub','Перейти к оплате','Проверьте баланс, задолженность и способ оплаты именно рекламного аккаунта MSGR.'],
];
?>
<div class="mr-billinggrid">
<?php foreach($billingCards as $p=>[$name,$account,$billingUrl,$button,$instruction]): $cache=$reports[$p]['cache']; [$spend,$currency]=mr_spend($cache['summary']??[]); ?>
<section class="mr-card mr-billingcard">
<div class="mr-cardhead"><h3><?=e($name)?></h3></div>
<p class="mr-billingid"><?=e($account)?></p>
<div class="mr-metric"><span>Расход на рекламу за выбранный период</span><b><?=e(mr_money($spend,$currency))?></b><span><?=$spend===null?'Отчёт ещё не получен':e('Отчёт от '.($cache['updated']??'—'))?></span></div>
<p class="mr-sub"><?=e($instruction)?></p>
<a class="btn btn--primary mr-billingbutton" href="<?=e($billingUrl)?>" target="_blank" rel="noopener noreferrer"><?=e($button)?> ↗</a>
</section>
<?php endforeach; ?>
</div>
<section class="mr-card mr-billingnotice"><h3>Перед оплатой</h3><p class="mr-sub" style="margin-top:7px">Расход в отчёте — не задолженность и не остаток счёта. Точные суммы, счета и квитанции доступны только в платёжных кабинетах. Проверьте аккаунт и сумму перед подтверждением. После пополнения активные или запланированные объявления могут возобновиться.</p><p class="mr-sub" style="margin-top:7px">MSGR не хранит платёжные данные и не проводит платежи. Для оплаты нужен доступ к соответствующей платформе.</p></section>
<?php elseif($tab==='settings'): ?>
<section class="mr-section"><h2>Отслеживание на сайте</h2><p class="mr-sub">Номера счётчиков, пиксель и подтверждение домена. Эти настройки публикуются на сайте, а секретные ключи API отчётов хранятся отдельно.</p></section>
<section class="mr-card mr-settings-editor">
<div class="mr-cardhead"><div><h2>Счётчики и настройки сайта</h2><p class="mr-sub"><?=e($trackingCol['hint'])?></p></div><a href="/admin/?p=history&amp;c=settings">История и откат →</a></div>
<?php if ($trackingError==='setup'): echo publish_setup_help(); ?>
<?php elseif ($trackingError!==''): ?><p class="flash flash--bad"><?=e($trackingError)?></p>
<?php elseif ($trackingData!==null): $miss=missing_translations($trackingData,$trackingCol['schema']); ?>
<?php if ($miss): ?><details class="flash flash--warn"><summary>Нет перевода: <?=count($miss)?> — на соответствующих языках будет русский текст</summary><ul class="small"><?php foreach(array_slice($miss,0,40) as $msg) echo '<li>'.e($msg).'</li>'; ?></ul></details><?php endif; ?>
<form method="post" action="/admin/?p=save" data-editor-form novalidate>
<?=csrf_field()?>
<input type="hidden" name="c" value="settings"><input type="hidden" name="sha" value="<?=e($trackingSha)?>"><input type="hidden" name="data" data-editor-out>
<div data-editor></div>
<script type="application/json" data-editor-schema><?=json_encode($trackingCol['schema'],JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)?></script>
<script type="application/json" data-editor-data><?=json_encode($trackingData,JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)?></script>
<div class="savebar"><input name="note" maxlength="120" placeholder="Что изменили? (необязательно, для истории)"><button class="btn btn--primary" type="submit">Сохранить и опубликовать</button><span class="muted small" data-dirty hidden>Есть несохранённые изменения</span></div>
</form>
<?php endif; ?>
</section>
<section class="mr-section" id="mr-services"><h2>Интеграции и обновление</h2><p class="mr-sub">Данные обновляются по запросу администратора. Отсутствующий отчёт не считается нулевым результатом.</p></section>
<div class="mr-statusline"><span class="mr-chip ok"><?=$available?> из <?=count($providers)?> · отчёты доступны</span><span class="mr-chip wait"><?=$connected-$available?> · ждут отчёт</span><span class="mr-chip off"><?=count($providers)-$connected?> · не настроено</span></div>
<?php if($storageError): ?><p class="flash flash--warn"><?=e($storageError)?></p><?php endif; ?>
<div class="mr-reportgrid">
<?php foreach($providers as $p=>[$label,$fields]):
    $cfg=$reports[$p]['cfg']; $cache=$reports[$p]['cache']; $hasReport=isset($cache['summary']);
?>
<section class="mr-card mr-report">
<div class="mr-cardhead"><h3><?=e($label)?></h3><span class="mr-chip <?=$hasReport?'ok':($cfg?'wait':'off')?>"><?=$hasReport?'Отчёт доступен':($cfg?'Ожидает отчёт':'Не настроено')?></span></div>
<?php if($hasReport): ?><p class="mr-sub">Обновлено: <?=e($cache['updated']??'—')?>. Возможна задержка данных платформы.</p>
<div class="mr-metricgrid"><?php foreach($cache['summary'] as $k=>$v): ?><div class="mr-metric"><span><?=e($k)?></span><b><?=e(is_numeric($v)?mr_num($v,floor((float)$v)==(float)$v?0:2):$v)?></b></div><?php endforeach; ?></div>
<?php if(!empty($cache['note'])): ?><p class="mr-sub"><?=e($cache['note'])?></p><?php endif; ?>
<?php elseif($cfg): ?><p class="mr-sub">Доступ сохранён, но нет отчёта за выбранный период. Проверьте права, статус кабинета и обновите отчёт.</p>
<?php else: ?><p class="mr-sub">Необходим доступ к аккаунту MSGR и настройка API.</p><?php endif; ?>
<?php if($p==='yd'): ?><p class="mr-sub">Кампания MSGR №717779131; только отчёты, расход с НДС.</p><?php endif; ?>
<?php if($isAdmin && $storage): ?>
<?php if($cfg): ?><form method="post" action="<?=e($url)?>"><?=csrf_field()?><input type="hidden" name="provider" value="<?=e($p)?>"><input type="hidden" name="action" value="refresh"><button class="btn">↻ Обновить отчёт</button></form><?php endif; ?>
<details class="mr-detail"><summary>Настроить доступ к API</summary>
<p class="mr-sub">Ключи хранятся на сервере вне public_html и не отображаются. Пустое поле оставляет прежнее значение. Только доступ к MSGR.</p>
<form method="post" autocomplete="off" action="<?=e($url)?>"><?=csrf_field()?><input type="hidden" name="provider" value="<?=e($p)?>"><input type="hidden" name="action" value="save">
<?php foreach($fields as $key=>$field):
    $secret=in_array($key,['client_secret','refresh_token','developer_token','oauth_token','access_token'],true);
    $default=$secret?'':($cfg[$key]??($p==='ym'&&$key==='counter_id'?'115223927':''));
?>
<label><?=e($field)?><input type="<?=$secret?'password':'text'?>" autocomplete="off" name="fields[<?=e($key)?>]" value="<?=e($default)?>" placeholder="<?=$secret && !empty($cfg[$key])?'Сохранено — не отображается':''?>"></label>
<?php endforeach; ?><button class="btn btn--primary">Сохранить доступ</button></form></details>
<?php endif; ?>
</section>
<?php endforeach; ?>
</div>
<p class="mr-foot">Отчёты только для чтения. Обновление не запускает объявления и не меняет рекламные бюджеты.</p>
<?php endif; ?>
</div>
<?php page_end(); ?>
