<?php
header('Content-Type: text/html; charset=utf-8');

$target_url = isset($_GET['url']) ? $_GET['url'] : '';

if (empty($target_url)) {
    die("<h2>URL missing!</h2> Example: <code>fetch.php?url=https://sscexam.cbexams.com/xyz/ViewCandResponse.aspx</code>");
}

// Base URL nikalna joint karne ke liye
$base_folder_url = substr($target_url, 0, strrpos($target_url, '/') + 1);
$query_string = parse_url($target_url, PHP_URL_QUERY);

?>

<!DOCTYPE html>
<html>
<head>
    <title>SSC Exam Fetcher - Full Multi-Part & Options Fix</title>
    <style>
        body { font-family: sans-serif; background: #f4f4f4; padding: 20px; color: #333; }
        .container { max-width: 900px; margin: auto; background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        .header { background: #226785; color: white; padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .section-box { background: #ffc107; color: #000; padding: 8px 15px; border-radius: 5px; font-weight: bold; display: inline-block; margin: 10px 0; width: 100%; box-sizing: border-box; font-size: 18px; text-align: center; border: 1px solid #e6ae00; }
        .q-card { border: 1px solid #ccc; padding: 15px; margin-bottom: 25px; border-radius: 5px; background: #fff; }
        .q-no { font-weight: bold; color: #226785; border-bottom: 1px solid #eee; padding-bottom: 5px; margin-bottom: 10px; font-size: 16px; }
        .option-row { display: flex; align-items: center; padding: 10px; border: 1px solid #eee; margin: 6px 0; border-radius: 4px; background: #fff; }
        .final-answer { margin-top: 15px; padding: 12px; background: #e8f5e9; border: 1px solid #c8e6c9; color: #2e7d32; font-weight: bold; border-radius: 4px; font-size: 18px; display: inline-block; }
        img { max-width: 100%; height: auto; display: block; margin: 5px 0; }
        .part-separator { border-top: 5px double #226785; margin: 50px 0; }
    </style>
</head>
<body>

<div class="container">
    <?php 
    $part_num = 1; 
    $has_more_parts = true;
    $first_header_done = false;

    while ($has_more_parts) {
        $file_name = ($part_num == 1) ? "ViewCandResponse.aspx" : "ViewCandResponse$part_num.aspx";
        $current_fetch_url = $base_folder_url . $file_name . "?" . $query_string;

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $current_fetch_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
        $html = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!$html || $http_code != 200 || strlen($html) < 1000) {
            $has_more_parts = false;
            break; 
        }

        $dom = new DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);

        if (!$first_header_done) {
            $examName = $xpath->evaluate("string(//select[@id='ddltest']/option[@selected='selected'])");
            $testDate = $xpath->evaluate("string(//td[contains(text(), 'Test Date')]/following-sibling::td[1])");
            $testTime = $xpath->evaluate("string(//td[contains(text(), 'Test Time')]/following-sibling::td[1])");
            
            echo '<div class="header">';
            echo '<h2>' . trim($examName) . '</h2>';
            echo '<p>Date: ' . trim($testDate, ": ") . ' | Shift: ' . trim($testTime, ": ") . '</p>';
            echo '</div>';
            $first_header_done = true;
        } else {
            echo '<div class="part-separator"></div>';
        }

        $currentSection = $xpath->evaluate("string(//span[@id='lblsubject'])");
        echo '<div class="section-box">' . ($currentSection ?: "PART " . $part_num) . '</div>';

        $questionTables = $xpath->query("//table[contains(@style, 'background-color: #e8edf3')]");

        foreach ($questionTables as $table) {
            $qNoText = $xpath->evaluate("string(.//font[@class='tdtext' and contains(text(), 'Q.No')])", $table);
            
            // Question Image: Sirf us TD se uthayenge jiski width 85% hai
            $qImgs = $xpath->query(".//td[@width='85%']//img", $table);

            echo "<div class='q-card'>";
            echo "<div class='q-no'>" . trim($qNoText) . "</div>";

            foreach ($qImgs as $img) {
                echo "<div><img src='" . $base_folder_url . $img->getAttribute('src') . "'></div>";
            }

            echo "<div style='margin-top:15px; font-weight:bold;'>Options:</div>";

            $correctOptionNumber = "";
            $optCount = 1;

            // Options Logic: Sirf un TRs ko lo jisme width='49%' wali TD hai (Jo options ke liye hoti hai)
            $optionRows = $xpath->query(".//tr[td[@width='49%']]", $table);

            foreach ($optionRows as $row) {
                $optImgNode = $xpath->query(".//td[@width='49%']//img", $row);
                
                if ($optImgNode->length > 0) {
                    // Check bgcolor from the small 2% width TD (Status cell)
                    $statusTd = $xpath->query("./td[@width='2%']", $row);
                    $bgColor = ($statusTd->length > 0) ? strtolower($statusTd->item(0)->getAttribute('bgcolor')) : "";

                    $full_opt_url = $base_folder_url . $optImgNode->item(0)->getAttribute('src');

                    // If Yellow or Green, it's the correct answer
                    if ($bgColor == "yellow" || $bgColor == "green") {
                        $correctOptionNumber = $optCount;
                    }

                    echo "<div class='option-row'>";
                    echo "<span style='min-width:30px; font-weight:bold;'>$optCount. </span>";
                    echo "<img src='$full_opt_url' style='margin:0;'>";
                    echo "</div>";
                    $optCount++;
                }
            }

            if ($correctOptionNumber !== "") {
                echo "<div class='final-answer'>Answer - $correctOptionNumber</div>";
            }

            echo "</div>";
        }
        $part_num++;
        if ($part_num > 20) break; 
    }
    ?>
</div>

</body>
</html>