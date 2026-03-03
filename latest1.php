<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* ======================
    DB CONNECTION DIRECT
====================== */

$host = "localhost";
$user = "cbtr_cbtrank";
$pass = "yy6Ob9TAEYJ5zW";
$db   = "cbtr_cbtrank";

$conn = new mysqli($host, $user, $pass, $db);

if($conn->connect_error){
    die("Connection Failed: " . $conn->connect_error);
}

/* ======================
    FILTER & DATE PICKER LOGIC
====================== */

$filter_slug = isset($_GET['exam_slug']) ? $_GET['exam_slug'] : '';
$filter_date = isset($_GET['filter_date']) ? $_GET['filter_date'] : date('Y-m-d');

// SQL Filter logic updated to handle the "Unknown column" error
$where_clauses = [];
if(!empty($filter_date)){
    $where_clauses[] = "DATE(latest_time) = '".$conn->real_escape_string($filter_date)."'";
}

$where_sql = "";
if(count($where_clauses) > 0){
    $where_sql = "WHERE " . implode(" AND ", $where_clauses);
}

$having_filter = '';
if(!empty($filter_slug)){
    $having_filter = "HAVING exam_slug = '".$conn->real_escape_string($filter_slug)."'";
}

/* ======================
    ORDER LOGIC
====================== */

$order_by = "ORDER BY latest_time DESC";

if(!empty($filter_slug)){
    $order_by = "ORDER BY t.exam_date ASC";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Analytics | Admin Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #4f46e5;
            --primary-hover: #4338ca;
            --bg: #f3f4f6;
            --text-main: #111827;
            --text-muted: #6b7280;
            --white: #ffffff;
            --border: #e5e7eb;
            --success: #10b981;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg);
            color: var(--text-main);
            margin: 0;
            padding: 20px;
            line-height: 1.5;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .box {
            background: var(--white);
            padding: 0;
            border-radius: 12px;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            border: 1px solid var(--border);
            overflow: hidden;
        }

        .header-section {
            padding: 25px 30px;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        h2 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        h2::before {
            content: '';
            width: 4px;
            height: 20px;
            background: var(--primary);
            border-radius: 10px;
        }

        .filter-form {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 15px;
            background: #f9fafb;
            padding: 20px 30px;
            border-bottom: 1px solid var(--border);
        }

        .input-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .input-group label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
        }

        select, input[type="date"] {
            padding: 10px 12px;
            border-radius: 8px;
            border: 1px solid var(--border);
            outline: none;
            font-size: 14px;
            font-family: inherit;
            background-color: white;
        }

        .btn-submit {
            padding: 0 30px;
            height: 42px;
            align-self: flex-end;
            background-color: var(--primary);
            color: white;            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-submit:hover {
            background-color: var(--primary-hover);
        }

        /* Copy Button Styling */
        .btn-copy {
            padding: 8px 16px;
            background-color: var(--success);
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-copy:hover { background-color: #059669; }

        .table-container {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }

        table th {
            background-color: #f9fafb;
            color: var(--text-muted);
            font-size: 12px;
            font-weight: 600;
            padding: 15px 20px;
            border-bottom: 1px solid var(--border);
        }

        table td {
            padding: 16px 20px;
            border-bottom: 1px solid var(--border);
            font-size: 14px;
        }

        .slug-badge {
            background: #fef2f2;
            color: #991b1b;
            padding: 2px 8px;
            border-radius: 6px;
            font-size: 12px;
            font-family: monospace;
        }

        .btn-view {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
        }

        .status-pill {
            display: inline-block;
            padding: 4px 10px;
            background: #ecfdf5;
            color: #065f46;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }

        .no-data {
            text-align: center;
            padding: 60px !important;
            color: var(--text-muted);
        }
    </style>
</head>
<body>

<div class="container">
    <div class="box">
        <div class="header-section">
            <h2>Latest Exam Activity</h2>
            <button onclick="copyLinks()" class="btn-copy">Copy All URLs</button>
        </div>

        <form method="GET" class="filter-form">
            <div class="input-group">
                <label>Select Exam</label>
                <select name="exam_slug">
                    <option value="">All Examinations</option>
                    <?php
                    $exams = $conn->query("SELECT title, slug FROM exams ORDER BY title ASC");
                    while($row = $exams->fetch_assoc()){
                        $selected = ($filter_slug == $row['slug']) ? 'selected' : '';
                        echo "<option value='".$row['slug']."' $selected>".$row['title']."</option>";
                    }
                    ?>
                </select>
            </div>

            <div class="input-group">
                <label>Activity Date</label>
                <input type="date" name="filter_date" value="<?php echo $filter_date; ?>">
            </div>

            <button type="submit" class="btn-submit">Apply Filters</button>
        </form>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Exam Name</th>
                        <th>Slug</th>
                        <th>Date</th>
                        <th>Shift/Time</th>
                        <th>URL</th>
                        <th>Latest Activity</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $sql = "
                    SELECT 
                        COALESCE(e.title, t.exam_slug) AS exam_name,
                        t.exam_slug,
                        t.exam_date,
                        t.exam_time,
                        MIN(t.url) AS sample_url,
                        MAX(t.latest_time) AS latest_time
                    FROM (
                        SELECT 
                            exam_slug,
                            test_date AS exam_date,
                            test_time_shift AS exam_time,
                            url,
                            GREATEST(COALESCE(created_at, '0000-00-00'), COALESCE(updated_at, '0000-00-00')) AS latest_time
                        FROM ssc_cbe_users_ranks
                        UNION ALL
                        SELECT 
                            exam_slug,
                            exam_date_raw AS exam_date,
                            exam_time_raw AS exam_time,
                            url,
                            GREATEST(COALESCE(created_at, '0000-00-00'), COALESCE(updated_at, '0000-00-00')) AS latest_time
                        FROM user_ranks
                    ) t
                    LEFT JOIN exams e 
                    ON e.slug COLLATE utf8mb4_general_ci = t.exam_slug COLLATE utf8mb4_general_ci
                    $where_sql
                    GROUP BY 
                        t.exam_slug,
                        t.exam_date,
                        t.exam_time
                    $having_filter
                    $order_by
                    ";

                    $result = $conn->query($sql);

                    if(!$result){
                        die("Query Error: " . $conn->error);
                    }

                    if($result->num_rows > 0){
                        while($row = $result->fetch_assoc()){
                            echo "<tr>";
                            echo "<td style='font-weight:600;'>".$row['exam_name']."</td>";
                            echo "<td><span class='slug-badge'>".$row['exam_slug']."</span></td>";
                            echo "<td>".$row['exam_date']."</td>";
                            echo "<td>".$row['exam_time']."</td>";
                            echo "<td><a href='".$row['sample_url']."' target='_blank' class='btn-view link-to-copy'>View Link</a></td>";
                            echo "<td><span class='status-pill'>".$row['latest_time']."</span></td>";
                            echo "</tr>";
                        }
                    } else {
                        echo "<tr><td colspan='6' class='no-data'>No results found for this date. Try changing the date filter.</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function copyLinks() {
    const links = document.querySelectorAll('.link-to-copy');
    let urls = [];
    links.forEach(link => urls.push(link.href));
    
    if (urls.length === 0) {
        alert("No URLs found to copy.");
        return;
    }

    const textArea = document.createElement("textarea");
    textArea.value = urls.join("\n");
    document.body.appendChild(textArea);
    textArea.select();
    try {
        document.execCommand('copy');
        alert("All " + urls.length + " URLs copied to clipboard!");
    } catch (err) {
        alert("Oops, unable to copy.");
    }
    document.body.removeChild(textArea);
}
</script>

</body>
</html>