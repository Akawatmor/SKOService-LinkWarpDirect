<?php
// php/index.php
session_start();
require_once 'db.php';

// Helper function to generate 6-character random code (Uppercase & Numbers only)
function generateCode($length = 6) {
    return substr(str_shuffle("0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, $length);
}

// --- LOGIC HANDLERS ---

// 1. Handle Redirection (Direct Logic)
$code = null;

// Clean trailing slash
if (isset($_SERVER['PATH_INFO']) && $_SERVER['PATH_INFO'] === '/') {
    header("Location: index.php" . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
    exit;
}

// Case A: Path Info (e.g. /index.php/ABCDEF)
if (isset($_SERVER['PATH_INFO']) && strlen($_SERVER['PATH_INFO']) > 1) {
    $code = trim($_SERVER['PATH_INFO'], '/');
}
// Case B: GET Parameter (e.g. ?c=ABCDEF)
elseif (isset($_GET['c'])) {
    $code = $_GET['c'];
}
// Case C: POST from 6-digit Form
elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['warp_digits'])) {
    $code = implode('', $_POST['warp_digits']);
}

if ($code) {
    // Uppercase normalization
    $code = strtoupper($code);
    
    $stmt = $pdo->prepare("SELECT url FROM links WHERE code = :code");
    $stmt->execute(['code' => $code]);
    $link = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($link) {
        header("Location: " . $link['url']);
        exit;
    } else {
        $error = "Link not found or expired: " . htmlspecialchars($code);
    }
}

// 2. Authentication Logic
$success = '';
$login_error = '';

// Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    header("Location: index.php");
    exit;
}

// Delete Link (Protected)
if (isset($_GET['delete']) && isset($_SESSION['user_id'])) {
    $id = $_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM links WHERE id = :id");
    $stmt->execute(['id' => $id]);
    header("Location: index.php?view=admin");
    exit;
}

// Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT id, password FROM users WHERE username = :username");
    $stmt->execute(['username' => $username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $username;
        // Redirect to remove post data or stay on admin view
        header("Location: index.php?view=admin");
        exit;
    } else {
        $login_error = "Invalid credentials.";
    }
}

// 3. Create Link Logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_link'])) {
    if (!isset($_SESSION['user_id'])) {
        header("Location: index.php");
        exit;
    }

    $url = filter_var($_POST['url'], FILTER_SANITIZE_URL);
    if (filter_var($url, FILTER_VALIDATE_URL)) {
        $maxRetries = 5;
        for ($i = 0; $i < $maxRetries; $i++) {
            $newCode = generateCode();
            try {
                $stmt = $pdo->prepare("INSERT INTO links (code, url) VALUES (:code, :url)");
                $stmt->execute(['code' => $newCode, 'url' => $url]);
                $success = "Link created successfully!";
                break;
            } catch (PDOException $e) {
                if ($i === $maxRetries - 1) $error = "Failed to generate code.";
            }
        }
    } else {
        $error = "Invalid URL.";
    }
}

// Determine View Mode
$view = $_GET['view'] ?? 'home';
if ($view === 'admin' && !isset($_SESSION['user_id'])) {
    $view = 'login';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LinkWarp Direct</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        // --- JS for Public View ---
        function handleInput(input, index) {
            // Auto Uppercase
            input.value = input.value.toUpperCase();

            // Focus Next
            if (input.value.length === 1) {
                const next = document.getElementById('digit-' + (index + 1));
                if (next) {
                    next.focus();
                } else {
                    // All filled? Check and Submit
                    checkAndSubmit();
                }
            }
        }

        function handleBackspace(event, input, index) {
            if (event.key === 'Backspace' && input.value.length === 0) {
                const prev = document.getElementById('digit-' + (index - 1));
                if (prev) prev.focus();
            }
        }

        function handlePaste(event) {
            event.preventDefault();
            const pasteData = (event.clipboardData || window.clipboardData).getData('text');
            // Clean: Uppercase and AlphaNumeric only
            const cleanData = pasteData.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 6);
            
            cleanData.split('').forEach((char, i) => {
                const input = document.getElementById('digit-' + i);
                if (input) input.value = char;
            });

            // Focus logic after paste
            if (cleanData.length < 6) {
                const nextInput = document.getElementById('digit-' + cleanData.length);
                if(nextInput) nextInput.focus();
            } else {
                checkAndSubmit();
            }
        }

        function checkAndSubmit() {
            // Check if all inputs have values
            const inputs = document.querySelectorAll('.warp-input');
            let fullCode = '';
            inputs.forEach(input => fullCode += input.value);
            
            if (fullCode.length === 6) {
                // Request said "check immediately"
                document.getElementById('warpForm').submit();
            }
        }

        // --- JS for Admin View ---
        function copyCode(code) {
             navigator.clipboard.writeText(code).then(() => {
                alert('Copied Code: ' + code);
            });
        }

        function copyLink(code) {
            // Construct Link based on current location
            const baseUrl = window.location.origin + window.location.pathname.replace('index.php', '');
            // Prefer query param style for reliability
            const link = `${baseUrl}index.php?c=${code}`;
            
            navigator.clipboard.writeText(link).then(() => {
                alert('Copied: ' + link);
            });
        }
    </script>
    <style>
        .warp-input {
            transition: all 0.2s;
            text-align: center;
        }
        .warp-input:focus {
            transform: scale(1.1);
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.3);
            z-index: 10;
        }
    </style>
</head>
<body class="bg-gray-100 min-h-screen flex flex-col items-center justify-center p-4 font-sans text-gray-800">

    <!-- Notification Messages -->
    <?php if (isset($error)): ?>
        <div class="fixed top-4 right-4 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded shadow-lg z-50">
            <?php echo $error; ?>
        </div>
    <?php endif; ?>
    <?php if (isset($success) && $success): ?>
        <div class="fixed top-4 right-4 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded shadow-lg z-50">
            <?php echo $success; ?>
        </div>
    <?php endif; ?>

    <div class="w-full max-w-md bg-white rounded-xl shadow-xl overflow-hidden p-8 space-y-6">
        
        <!-- Header -->
        <div class="text-center">
            <h1 class="text-3xl font-extrabold text-blue-600 tracking-tight">LinkWarp <span class="text-gray-700">Direct</span></h1>
            <p class="text-gray-400 text-sm mt-1">Enter your warp code to travel</p>
        </div>

        <?php if ($view === 'home'): ?>
            <!-- Public Warp Interface -->
            <form id="warpForm" method="POST" action="index.php" class="space-y-6">
                <div class="flex justify-between gap-2">
                    <?php for($i=0; $i<6; $i++): ?>
                        <input type="text" 
                            name="warp_digits[]" 
                            id="digit-<?php echo $i; ?>"
                            maxlength="1" 
                            class="warp-input w-full h-14 border-2 border-gray-300 rounded-lg text-2xl font-bold bg-gray-50 focus:outline-none focus:bg-white text-gray-700 uppercase"
                            required autocomplete="off"
                            oninput="handleInput(this, <?php echo $i; ?>)"
                            onkeydown="handleBackspace(event, this, <?php echo $i; ?>)"
                            onpaste="handlePaste(event)"
                        >
                    <?php endfor; ?>
                </div>
                
                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-4 rounded-lg transition duration-200 shadow-md transform active:scale-95">
                    WARP NOW
                </button>
            </form>

            <div class="border-t border-gray-200 pt-4 text-center">
                <a href="?view=admin" class="text-xs text-gray-400 hover:text-gray-600 transition">
                    Create Link
                </a>
            </div>

        <?php elseif ($view === 'login'): ?>
            <!-- Login Interface -->
            <form method="POST" class="space-y-4">
                <h2 class="text-xl font-bold text-gray-700 text-center">Admin Access</h2>
                <?php if ($login_error): ?>
                    <p class="text-red-500 text-sm text-center"><?php echo $login_error; ?></p>
                <?php endif; ?>
                <div>
                    <label class="block text-gray-600 text-sm font-semibold mb-2">Username</label>
                    <input type="text" name="username" class="w-full border border-gray-300 px-4 py-2 rounded-lg focus:outline-none focus:border-blue-500 transition" required>
                </div>
                <div>
                    <label class="block text-gray-600 text-sm font-semibold mb-2">Password</label>
                    <input type="password" name="password" class="w-full border border-gray-300 px-4 py-2 rounded-lg focus:outline-none focus:border-blue-500 transition" required>
                </div>
                <div class="flex gap-2">
                    <a href="?view=home" class="flex-1 block text-center border border-gray-300 text-gray-600 font-bold py-2 rounded-lg hover:bg-gray-50">Back</a>
                    <button type="submit" name="login" class="flex-1 bg-gray-800 hover:bg-gray-900 text-white font-bold py-2 rounded-lg transition">Login</button>
                </div>
            </form>

        <?php else: // Admin Dashboard ?>
            
            <!-- Dashboard Interface -->
            <div class="space-y-6">
                <div class="flex justify-between items-center text-sm text-gray-500 border-b pb-2">
                    <span>User: <strong><?php echo htmlspecialchars($_SESSION['username']); ?></strong></span>
                    <a href="?action=logout" class="text-red-500 hover:text-red-700">Logout</a>
                </div>

                <form method="POST" class="space-y-3">
                    <label class="block text-sm font-bold text-gray-700">Create New Warp Link</label>
                    <div class="flex gap-2">
                        <input type="url" name="url" placeholder="https://example.com" class="flex-1 border border-gray-300 px-3 py-2 rounded-lg focus:outline-none focus:border-blue-500" required>
                        <button type="submit" name="create_link" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg font-bold">Shorten</button>
                    </div>
                </form>

                <div class="mt-6">
                    <h3 class="text-sm font-bold text-gray-500 uppercase tracking-wider mb-2">Recent Links</h3>
                    <div class="overflow-y-auto max-h-60 space-y-2">
                        <?php
                        $stmt = $pdo->query("SELECT * FROM links ORDER BY created_at DESC LIMIT 20");
                        $links = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        if (count($links) > 0):
                            foreach ($links as $row):
                        ?>
                        <div class="bg-gray-50 p-3 rounded-lg border border-gray-100 text-sm hover:shadow-sm transition">
                            <div class="flex justify-between items-center mb-1">
                                <!-- Code & Copy -->
                                <div class="flex items-center gap-2">
                                    <span class="font-mono font-bold text-blue-600 text-lg bg-blue-50 px-2 rounded"><?php echo $row['code']; ?></span>
                                    
                                    <!-- Copy Code -->
                                    <button onclick="copyCode('<?php echo $row['code']; ?>')" class="text-gray-400 hover:text-green-600" title="Copy Code">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                        </svg>
                                    </button>

                                    <!-- Copy Link -->
                                    <button onclick="copyLink('<?php echo $row['code']; ?>')" class="text-gray-400 hover:text-blue-500" title="Copy Link">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                        </svg>
                                    </button>
                                </div>
                                
                                <!-- Actions -->
                                <div class="flex items-center gap-3">
                                    <a href="?c=<?php echo $row['code']; ?>" target="_blank" class="text-xs text-blue-400 hover:text-blue-600">Test</a>
                                    <a href="?view=admin&delete=<?php echo $row['id']; ?>" onclick="return confirm('Are you sure you want to delete this link?');" class="text-gray-400 hover:text-red-500" title="Delete">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </a>
                                </div>
                            </div>
                            <div class="truncate text-gray-500 text-xs" title="<?php echo htmlspecialchars($row['url']); ?>">
                                <?php echo htmlspecialchars($row['url']); ?>
                            </div>
                        </div>
                        <?php 
                            endforeach; 
                        else:
                        ?>
                            <div class="text-center text-gray-400 py-4">No links created yet.</div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="text-center pt-2">
                    <a href="?view=home" class="text-xs text-gray-400 hover:text-gray-600">Back to Home</a>
                </div>
            </div>

        <?php endif; ?>

    </div>

    <?php if ($view === 'home'): ?>
        <div class="mt-8 text-gray-400 text-sm font-medium tracking-wide">
            AkaSKO@2026 Experimental.
        </div>
    <?php endif; ?>

</body>
</html>
