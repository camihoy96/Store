<?php
// logout_transition.php
$message = isset($_SESSION['logout_message']) ? $_SESSION['logout_message'] : "You have been logged out";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SJE Rice Trading</title>
<!-- ===== FAVICON ===== -->
<link rel="icon" type="image/png" sizes="96x96" href="/image/favicon/favicon-96x96.png?v=3">
<link rel="icon" type="image/svg+xml" href="/image/favicon/favicon.svg?v=3">
<link rel="shortcut icon" href="/image/favicon/favicon.svg?v=3">
<link rel="apple-touch-icon" sizes="180x180" href="/image/favicon/apple-touch-icon.png?v=3">
<link rel="manifest" href="/image/favicon/site.webmanifest">
<meta name="msapplication-TileColor" content="#ff8800">
<meta name="theme-color" content="#111318">
<!-- ===== END FAVICON ===== -->
    <style>
        body {
            background: linear-gradient(135deg, #1a1a2e, #16213e);
            height: 100vh;
            margin: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: 'Arial', sans-serif;
            color: white;
            overflow: hidden;
        }
        
        .logout-container {
            text-align: center;
            z-index: 10;
        }
        
        h1 {
            font-size: 2.5rem;
            margin-bottom: 2rem;
        }
        
        .loader {
            width: 80px;
            height: 80px;
            margin: 0 auto;
            position: relative;
        }
        
        .loader:before {
            content: '';
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 8px solid rgba(255, 255, 255, 0.1);
            position: absolute;
            top: 0;
            left: 0;
        }
        
        .loader:after {
            content: '';
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 8px solid transparent;
            border-top-color: #fff;
            position: absolute;
            top: 0;
            left: 0;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .confetti {
            position: absolute;
            width: 10px;
            height: 10px;
            background-color: #f00;
            opacity: 0;
        }
        
        .message {
            margin-top: 2rem;
            font-size: 1.2rem;
            opacity: 0;
            animation: fadeIn 1s forwards 1s;
        }
        
        @keyframes fadeIn {
            to { opacity: 1; }
        }
    </style>
</head>
<body>
    <div class="logout-container">
        <h1>Logging Out</h1>
        <div class="loader"></div>
        <div class="message"><?php echo htmlspecialchars($message); ?></div>
    </div>

    <script>
        // Create confetti effect
        function createConfetti() {
            const colors = ['#f00', '#0f0', '#00f', '#ff0', '#f0f', '#0ff'];
            for (let i = 0; i < 100; i++) {
                const confetti = document.createElement('div');
                confetti.className = 'confetti';
                confetti.style.backgroundColor = colors[Math.floor(Math.random() * colors.length)];
                confetti.style.left = Math.random() * 100 + 'vw';
                confetti.style.top = -10 + 'px';
                confetti.style.transform = 'rotate(' + Math.random() * 360 + 'deg)';
                document.body.appendChild(confetti);
                
                // Animate each confetti piece
                animateConfetti(confetti);
            }
        }
        
        function animateConfetti(element) {
            const duration = Math.random() * 3 + 2;
            const animation = element.animate([
                { top: '-10px', opacity: 0 },
                { top: '10%', opacity: 1 },
                { top: '100vh', opacity: 0 }
            ], {
                duration: duration * 1000,
                delay: Math.random() * 2000
            });
            
            animation.onfinish = () => element.remove();
        }
        
        // Start animations
        setTimeout(createConfetti, 500);
        
        // Redirect after animations complete
        setTimeout(() => {
            window.location.href = "../index.php";
        }, 3000);
    </script>
</body>
</html>