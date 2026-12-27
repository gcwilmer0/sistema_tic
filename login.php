<?php
require_once __DIR__ . '/config/conexion.php';

if (!empty($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario  = trim($_POST['usuario'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($usuario === '' || $password === '') {
        $error = "Ingrese su usuario y contraseña.";
    } else {
        try {
            $sql = "SELECT UsuarioID, NombreUsuario, NombreCompleto, PasswordHash, Rol 
                    FROM dbo.Usuarios 
                    WHERE LTRIM(RTRIM(NombreUsuario)) = ? AND Estado = 1";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$usuario]);
            $user = $stmt->fetch();

            $hashGuardado = $user ? trim((string)$user['PasswordHash']) : '';
            $claveValida  = $user && (password_verify($password, $hashGuardado) || hash_equals($hashGuardado, $password));

            if ($claveValida) {
                session_regenerate_id(true);
                $_SESSION['user_id']   = (int)$user['UsuarioID'];
                $_SESSION['user_name'] = $user['NombreCompleto'] ?: $user['NombreUsuario'];
                $_SESSION['user_rol']  = $user['Rol'];

                header("Location: index.php");
                exit();
            } else {
                $error = "Usuario o contraseña incorrectos.";
            }
        } catch (Exception $e) {
            $error = "Error en el sistema: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - Sistema TIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', system-ui, sans-serif;
        }
        .login-card {
            width: 100%;
            max-width: 400px;
            border-radius: 14px;
            border: 0;
        }
    </style>
</head>
<body>
    <div class="card login-card shadow-lg p-4 bg-white">
        <div class="text-center mb-4">
            <div class="mb-2">
                <span class="badge bg-primary-subtle text-primary fw-semibold px-3 py-2 rounded-pill">
                    ECOSEM HUARAUCACA
                </span>
            </div>
            <i class="bi bi-pc-display-horizontal text-primary fs-1"></i>
            <h3 class="fw-bold mt-2 mb-0 text-dark">SISTEMA TIC</h3>
            <p class="text-muted small">Panel Integrado de Tecnología y Soporte</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger py-2 small">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" autocomplete="off">
            <div class="mb-3">
                <label class="form-label small fw-bold text-secondary">Usuario</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                    <input type="text" name="usuario" class="form-control" placeholder="Ej: admin" required autofocus>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label small fw-bold text-secondary">Contraseña</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-key"></i></span>
                    <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 fw-bold">
                <i class="bi bi-box-arrow-in-right me-1"></i> Ingresar al Sistema
            </button>
        </form>
    </div>
</body>
</html>