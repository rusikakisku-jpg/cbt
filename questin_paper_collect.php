<?php
/************************************************************
 * CBEXAMS SMART PART-AWARE SECTION FETCHER
 * exam_id + test_date + test_time + ALL sections
 * + QUESTION + OPTION + RIGHT ANSWER EXTRACTION
 ************************************************************/

require_once __DIR__ . '/config.php';

/* ---------- Fetch helper ---------- */
function cb_fetch($url, $timeout = 20) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (CBEXAMS Smart Fetcher)',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);
    return $html;
}

/* ---------- clean image URL ---------- */
function cb_clean_image_url($src) {
    if (!$src) return '';
    return preg_replace('/\?.*$/', '', $src);
}

/* ---------- absolute image URL ---------- */
function cb_absolute_image_url($src, $pageUrl) {
    if (!$src) return '';
    if (preg_match('#^https?://#i', $src)) return $src;

    $p = parse_url($pageUrl);
    if (!$p || empty($p['scheme']) || empty($p['host'])) return $src;

    $baseDir = rtrim(dirname($p['path']), '/');
    return $p['scheme'].'://'.$p['host'].$baseDir.'/'.ltrim($src,'/');
}

/* ---------- STEP 1: latest URL ---------- */
$row = $pdo->query("
    SELECT url FROM valid_answerkey_urls
    ORDER BY id DESC LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

if (!$row || empty($row['url'])) {
    echo "No latest URL found";
    exit;
}

$latest_url = trim($row['url']);

/* ---------- STEP 2: exam_id ---------- */
$exam_id = null;
$path = parse_url($latest_url, PHP_URL_PATH);
if ($path && preg_match('#/([a-z0-9]+qchallenge)#i', $path, $m)) {
    $exam_id = strtolower($m[1]);
}

/* ---------- STEP 3: open FIRST page ---------- */
$html = cb_fetch($latest_url);
if (!$html) {
    echo "Failed to fetch base page";
    exit;
}

libxml_use_internal_errors(true);
$dom = new DOMDocument();
@$dom->loadHTML(mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8'));
$xp = new DOMXPath($dom);

/* ---------- STEP 4: detect PART count ---------- */
$partInputs = $xp->query("//input[starts-with(@name,'P')]");
$total_parts = $partInputs->length;

/* ---------- STEP 5: fetch test date & shift ---------- */
$test_date = null;
$test_time_shift = null;

$tds = $xp->query("
    //table[contains(translate(@bgcolor,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz'),'d4cab6')]
    //td[contains(concat(' ', normalize-space(@class), ' '), ' bld ')]
");

$vals = [];
foreach ($tds as $td) {
    $txt = trim(preg_replace('/\s+/u',' ', $td->textContent));
    $txt = preg_replace('/^[\:\s]+/u','', $txt);
    $vals[] = $txt;
}

for ($i=0;$i<count($vals);$i+=2) {
    $label = strtolower($vals[$i] ?? '');
    $value = $vals[$i+1] ?? '';
    if ($label === 'test date') $test_date = $value;
    if (strpos($label,'test time') !== false || strpos($label,'shift') !== false)
        $test_time_shift = $value;
}

/* ---------- STEP 6: build PART-wise URLs ---------- */
$pu = parse_url($latest_url);
$basePath = preg_replace('#ViewCandResponse\d*\.aspx#i','ViewCandResponse.aspx',$pu['path']);
$query = isset($pu['query']) ? '?' . $pu['query'] : '';
$baseUrl = $pu['scheme'].'://'.$pu['host'].$basePath;

/* ---------- STEP 7 & 8: sections + questions ---------- */
$all_questions = [];

for ($p=1;$p<=max(1,$total_parts);$p++) {

    $url = ($p===1)
        ? $baseUrl.$query
        : preg_replace('#ViewCandResponse\.aspx#i','ViewCandResponse'.$p.'.aspx',$baseUrl).$query;

    $htmlP = cb_fetch($url);
    if (!$htmlP) continue;

    $domP = new DOMDocument();
    @$domP->loadHTML(mb_convert_encoding($htmlP,'HTML-ENTITIES','UTF-8'));
    $xpP = new DOMXPath($domP);

    $secNode = $xpP->query("//span[@id='lblsubject']")->item(0);
    $section = $secNode
        ? trim(preg_replace('/.*\((.*?)\).*/','$1',$secNode->textContent))
        : "PART-$p";

    $tables = $xpP->query("//table[@width='100%']");

    foreach ($tables as $tbl) {

        /* QUESTION */
        $qImg = $xpP->query(".//tr[.//font[contains(text(),'Q.No')]]//img",$tbl)->item(0);
        if (!$qImg) continue;

        $question = cb_absolute_image_url(
            cb_clean_image_url($qImg->getAttribute('src')),
            $url
        );

        /* OPTIONS */
        $options = [];
        $optRows = $xpP->query(".//tr[td[@width='49%']//img]", $tbl);

        foreach ($optRows as $rowOpt) {

            $imgNode = $xpP->query(".//img",$rowOpt)->item(0);
            if (!$imgNode) continue;

            $leftTd = $xpP->query("./td[@width='2%']",$rowOpt)->item(0);
            $bg = $leftTd ? strtolower($leftTd->getAttribute('bgcolor')) : '';

            $isRight = in_array($bg,['green','yellow']);

            $options[] = [
                'img'   => cb_absolute_image_url(
                    cb_clean_image_url($imgNode->getAttribute('src')),
                    $url
                ),
                'right' => $isRight
            ];
        }

        $all_questions[] = [
            'section'=>$section,
            'question'=>$question,
            'options'=>$options
        ];
    }
}

/* ---------- FINAL OUTPUT (IMAGE VIEW) ---------- */
echo "<h2>Exam ID: ".($exam_id ?: 'N/A')."</h2>";
echo "<p><b>Test Date:</b> ".($test_date ?: 'N/A')."</p>";
echo "<p><b>Test Time / Shift:</b> ".($test_time_shift ?: 'N/A')."</p>";
echo "<hr>";

foreach ($all_questions as $q) {

    echo "<h3>SECTION: {$q['section']}</h3>";

    echo "<div style='margin-bottom:10px;'>";
    echo "<b>Question:</b><br>";
    echo "<img src='{$q['question']}' style='max-width:100%;border:1px solid #ccc;'>";
    echo "</div>";

    echo "<b>Options:</b><br>";

    foreach ($q['options'] as $o) {
        echo "<div style='margin:6px 0;'>";
        echo "<img src='{$o['img']}' style='max-width:90%;border:2px solid ".
             ($o['right'] ? 'green' : '#ccc').";'>";
        if ($o['right']) {
            echo " <span style='color:green;font-weight:bold;'>✔ RIGHT ANSWER</span>";
        }
        echo "</div>";
    }

    echo "<hr>";
}
