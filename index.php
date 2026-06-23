<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home - AAA FMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
        body, html { height: 100%; background-color: #f1f5f9; display: flex; flex-direction: column; overflow: hidden; }

        /* 1. Official College Header Section */
        .college-header { background-color: #ffffff; padding: 15px 40px; display: flex; align-items: center; justify-content: center; gap: 20px; width: 100%; border-bottom: 1px solid #e2e8f0; }
        .college-logo { height: 85px; width: auto; }
        .header-text { text-align: center; }
        .header-text h1 { color: #cc0000; font-size: 1.8rem; font-weight: bold; letter-spacing: 0.5px; margin-bottom: 4px; }
        .header-text .subtitle { color: #334155; font-size: 1rem; font-weight: 600; margin-bottom: 2px; }
        .header-text .location { color: #64748b; font-size: 0.85rem; }

        /* 2. System Label Dark Banner */
        .system-banner { background-color: #0f4c75; color: #ffffff; text-align: center; padding: 12px 0; font-size: 1.2rem; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; width: 100%; }

        /* 3. Main Campus Background Area */
        .main-hero-area { flex-grow: 1; background: linear-gradient(rgba(15, 23, 42, 0.4), rgba(15, 23, 42, 0.4)), url('https://ik.imagekit.io/loganaimage/college%20image.jpg') no-repeat center center; background-size: cover; display: flex; justify-content: center; align-items: center; padding: 20px; position: relative; }

        /* 4. Center Login White Box Component */
        .login-card { background-color: #ffffff; width: 100%; max-width: 440px; padding: 40px 35px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3); text-align: center; }
        .login-card h2 { font-size: 1.75rem; color: #1e293b; margin-bottom: 25px; font-weight: bold; text-transform: capitalize; }

        .form-input-field { width: 100%; padding: 14px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.95rem; margin-bottom: 16px; outline: none; color: #334155; }
        .form-input-field:focus { border-color: #007bff; box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.15); }

        .login-submit-button { width: 100%; background-color: #007bff; color: #ffffff; font-size: 1rem; font-weight: bold; padding: 14px; border: none; border-radius: 6px; cursor: pointer; text-transform: uppercase; transition: background-color 0.2s; margin-bottom: 25px; }
        .login-submit-button:hover { background-color: #0056b3; }

        /* Help Info Bullets */
        .info-notes-container { text-align: left; border-top: 1px solid #f1f5f9; padding-top: 15px; }
        .info-notes-container p { font-size: 0.85rem; color: #475569; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
        .info-notes-container p::before { content: "•"; color: #475569; font-size: 1.2rem; }
        .info-notes-container a { color: #007bff; text-decoration: none; font-weight: 600; }
        .error-message { color: #ef4444; font-size: 0.85rem; font-weight: bold; margin-bottom: 12px; text-align: center; }

        /* 5. Clean Institutional Footer */
        .college-footer { background-color: #0f4c75; color: #ffffff; text-align: center; padding: 12px 0; font-size: 0.9rem; font-weight: 500; width: 100%; }
    </style>
</head>
<body>

    <header class="college-header">
        <img class="college-logo" src="https://ik.imagekit.io/loganaimage/college%20logo.png" alt="AAACET Emblem">
        <div class="header-text">
            <h1>AAA COLLEGE OF ENGINEERING AND TECHNOLOGY</h1>
            <div class="subtitle">An Autonomous Institution</div>
            <div class="location">Amathur, Sivakasi - 626 005</div>
        </div>
    </header>

    <div class="system-banner">
        Facility Management System
    </div>

    <main class="main-hero-area">
        <div class="login-card">
            <h2>Login</h2>
            
            <?php if (isset($_GET['error'])): ?>
                <div class="error-message">Invalid Username or Password!</div>
            <?php endif; ?>

            <form action="login_process.php" method="POST">
    <input class="form-input-field" type="text" name="username" placeholder="Username" required autocomplete="off">
    <input class="form-input-field" type="password" name="password" placeholder="Password" required>
    <button class="login-submit-button" type="submit">Login</button>
</form>

            <div class="info-notes-container">
                <p>Faculty can use their college username.</p>
                <p>Queries? <a href="mailto:AAAIMS@aaacet.ac.in">AAAIMS@aaacet.ac.in</a></p>
            </div>
        </div>
    </main>

    <footer class="college-footer">
        Developed by Department of Artificial Intelligence and Data Science
    </footer>

</body>
</html>