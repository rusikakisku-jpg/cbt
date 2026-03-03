                                                                                                                                <?php
                                                                                                                                ob_start();
                                                                                                                                if (session_status() === PHP_SESSION_NONE) {
                                                                                                                                        session_start();
                                                                                                                                }
                                                                                                                                $db_host = 'localhost';
                                                                                                                                $db_name = 'cbtr_cbtrank';
                                                                                                                                $db_user = 'cbtr_cbtrank';
                                                                                                                                $db_pass = 'yy6Ob9TAEYJ5zW';
                                                                                                                                $dsn = "mysql:host=$db_host;dbname=$db_name;charset=utf8mb4";
                                                                                                                                try {
                                                                                                                                        $pdo = new PDO($dsn, $db_user, $db_pass, [
                                                                                                                                                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                                                                                                                                                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                                                                                                                                                                    PDO::ATTR_EMULATE_PREPARES   => false,
                                                                                                                                                                        ]);
                                                                                                                                                                        } catch (PDOException $e) {
                                                                                                                                                                                die("Database connection failed: " . $e->getMessage());
                                                                                                                                                                        }
                                                                                                                                                                        define('BASE_URL', 'https://setup.cbtrank.com/');
                                                                                                                      