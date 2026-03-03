<?php
header('Content-Type: text/html; charset=utf-8');

// URLs ko fetch karne ka logic
$urls_input = isset($_POST['urls']) ? $_POST['urls'] : '';
$urls_array = array_filter(array_map('trim', explode("\n", $urls_input)));

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SSC Multi-Exam Dashboard - Professional View</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #1e293b;
            --accent: #2563eb;
            --gold: #fbbf24;
            --bg: #f1f5f9;
            --white: #ffffff;
            --border: #e2e8f0;
        }

        @page { size: A4 portrait; margin: 10mm; }

        body { 
            font-family: 'Poppins', sans-serif; 
            background: var(--bg); 
            margin: 0; padding: 20px 0; 
            color: #1e293b;
        }

        /* Input Form Area */
        .input-area {
            max-width: 800px;
            margin: 0 auto 40px auto;
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        textarea {
            width: 100%;
            height: 120px;
            padding: 12px;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-family: monospace;
            margin-bottom: 15px;
            resize: vertical;
        }

        .btn-fetch {
            background: var(--accent);
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            width: 100%;
            font-size: 16px;
        }

        .download-btn {
            position: fixed; bottom: 30px; right: 30px;
            background: #10b981; color: white;
            padding: 12px 24px; border-radius: 50px;
            font-weight: bold; box-shadow: 0 10px 20px rgba(16, 185, 129, 0.3);
            z-index: 1000; border: none; cursor: pointer;
        }

        /* Main Container */
        .container { 
            width: 210mm; max-width: 100%;
            margin: auto; background: var(--white);
            padding: 15mm; box-sizing: border-box;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.05);
            border-radius: 4px; border: 1px solid #d1d5db;
            word-wrap: break-word; overflow-wrap: break-word;
        }

        .exam-block { border-bottom: 5px double var(--primary); margin-bottom: 50px; padding-bottom: 30px; }
        .exam-block:last-child { border: none; }

        .header { border-bottom: 3px solid var(--primary); padding-bottom: 20px; margin-bottom: 30px; text-align: center; }
        .header h2 { margin: 0; font-size: 20px; color: var(--primary); text-transform: uppercase; }

        .info-bar { 
            margin-top: 15px; padding: 10px; background: #f8fafc;
            border-radius: 6px; font-size: 14px;
            display: flex; justify-content: center; gap: 20px;
            color: #475569; border: 1px solid var(--border);
        }

        .section-box { 
            background: var(--gold); color: #000; padding: 10px; 
            border-radius: 4px; font-weight: 800; display: block; 
            margin: 20px 0; text-transform: uppercase; font-size: 14px; 
            text-align: center; border: 1px solid #d97706;
        }

        .q-card { 
            border: 1px solid var(--border); padding: 20px; 
            margin-bottom: 25px; border-radius: 8px;
            page-break-inside: avoid; background: #fff;
            overflow: hidden;
        }

        .q-no { background: var(--primary); color: white; padding: 2px 10px; border-radius: 4px; font-size: 12px; margin-bottom: 10px; display: inline-block; }
        .option-row { display: flex; align-items: flex-start; padding: 10px 0; border-bottom: 1px solid #f8fafc; }
        .opt-num { min-width: 30px; font-weight: 800; color: var(--accent); font-size: 14px; }
        .final-answer { margin-top: 15px; padding: 10px 15px; background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; font-weight: bold; border-radius: 6px; }

        img { max-width: 100%; height: auto; display: block; margin: 5px 0; }

        @media print {
            .input-area, .download-btn { display: none; }
            body { background: white; padding: 0; }
            .container { width: 100% !important; border: none; box-shadow: none; padding: 5mm; }
        }
    </style>
</head>
<body>

<div class="input-area">
    <h3 style="margin-top:0; color:var(--primary);">Paste Multiple URLs (Line by Line)</h3>
    <form method="POST">
        <textarea name="urls" placeholder="https://sscexam.cbexams.com/...\nhttps://sscexam.cbexams.com/..."><?php echo htmlspecialchars($urls_input); ?></textarea>
        <button type="submit" class="btn-fetch">Fetch All Exam Data</button>
    </form>
</div>

<?php if (!empty($urls_array)): ?>
    <button class="download-btn" onclick="window.print()">Download / Print All PDF</button>

    <div class="container">
        <?php foreach ($urls_array as $target_url): 
            $base_folder_url = substr($target_url, 0, strrpos($target_url, '/') + 1);
            $query_string = parse_url($target_url, PHP_URL_QUERY);
            
            echo "<div class='exam-block'>";
            
            $part_num = 1; $has_more_parts = true; $first_header_done = false;

            while ($has_more_parts) {
                $file_name = ($part_num == 1) ? "ViewCandResponse.aspx" : "ViewCandResponse$part_num.aspx";
                $current_fetch_url = $base_folder_url . $file_name . "?" . $query_string;

                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $current_fetch_url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
                $html = curl_exec($ch);
                $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if (!$html || $http_code != 200 || strlen($html) < 1000) { $has_more_parts = false; break; }

                $dom = new DOMDocument(); @$dom->loadHTML($html);
                $xpath = new DOMXPath($dom);

                if (!$first_header_done) {
                    $examName = $xpath->evaluate("string(//select[@id='ddltest']/option[@selected='selected'])");
                    $testDate = $xpath->evaluate("string(//td[contains(text(), 'Test Date')]/following-sibling::td[1])");
                    $testTime = $xpath->evaluate("string(//td[contains(text(), 'Test Time')]/following-sibling::td[1])");
                    echo '<div class="header"><h2>' . trim($examName) . '</h2><div class="info-bar"><span>📅 ' . trim($testDate, ": ") . '</span><span>⏰ ' . trim($testTime, ": ") . '</span></div></div>';
                    $first_header_done = true;
                }

                $currentSection = $xpath->evaluate("string(//span[@id='lblsubject'])");
                echo '<div class="section-box">' . ($currentSection ?: "PART " . $part_num) . '</div>';

                $questionTables = $xpath->query("//table[contains(@style, 'background-color: #e8edf3')]");
                foreach ($questionTables as $table) {
                    $qNoText = $xpath->evaluate("string(.//font[@class='tdtext' and contains(text(), 'Q.No')])", $table);
                    $qImgs = $xpath->query(".//td[@width='85%']//img", $table);

                    echo "<div class='q-card'><span class='q-no'>" . trim($qNoText) . "</span>";
                    foreach ($qImgs as $img) { echo "<div><img src='" . $base_folder_url . $img->getAttribute('src') . "'></div>"; }
                    echo "<div class='options-label'>Options</div>";

                    $correctOptionNumber = ""; $optCount = 1;
                    $optionRows = $xpath->query(".//tr[td[@width='49%']]", $table);
                    foreach ($optionRows as $row) {
                        $optImgNode = $xpath->query(".//td[@width='49%']//img", $row);
                        if ($optImgNode->length > 0) {
                            $statusTd = $xpath->query("./td[@width='2%']", $row);
                            $bgColor = ($statusTd->length > 0) ? strtolower($statusTd->item(0)->getAttribute('bgcolor')) : "";
                            if ($bgColor == "yellow" || $bgColor == "green") { $correctOptionNumber = $optCount; }
                            echo "<div class='option-row'><div class='opt-num'>$optCount.</div><div style='flex:1'><img src='" . $base_folder_url . $optImgNode->item(0)->getAttribute('src') . "'></div></div>";
                            $optCount++;
                        }
                    }
                    if ($correctOptionNumber !== "") { echo "<div class='final-answer'>Answer: Option $correctOptionNumber</div>"; }
                    echo "</div>";
                }
                $part_num++; if ($part_num > 20) break;
            }
            echo "</div>"; // End exam-block
        endforeach; ?>
    </div>

    <script type="text/javascript">
        window.onload = function() {
            // Wait for all images to load before printing
            const images = document.getElementsByTagName('img');
            let loadedCount = 0;
            const totalImages = images.length;

            if(totalImages === 0) {
                window.print();
            } else {
                for (let i = 0; i < totalImages; i++) {
                    if (images[i].complete) {
                        loadedCount++;
                    } else {
                        images[i].addEventListener('load', () => {
                            loadedCount++;
                            if (loadedCount === totalImages) {
                                setTimeout(() => { window.print(); }, 1000);
                            }
                        });
                        images[i].addEventListener('error', () => {
                            loadedCount++; // Count error as "done" so it doesn't hang
                            if (loadedCount === totalImages) {
                                setTimeout(() => { window.print(); }, 1000);
                            }
                        });
                    }
                }
                // Fallback agar event trigger na ho
                if (loadedCount === totalImages) {
                    setTimeout(() => { window.print(); }, 1000);
                }
            }
        };
    </script>
<?php endif; ?>

</body>
</html>