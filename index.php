<?php
// Инициализация сессии должна быть в самом начале
session_start();
header('Content-Type: text/html; charset=UTF-8');

$pdo = new PDO('mysql:host=localhost;dbname=u82282', 'u82282', '9786483');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ========== ВЫХОД ==========
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit();
}

// ========== АВТОРИЗАЦИЯ ==========
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['auth_login'])) {
    $login = $_POST['login'] ?? '';
    $pass = $_POST['pass'] ?? '';

    $stmt = $pdo->prepare("SELECT id, pass FROM application WHERE login = ?");
    $stmt->execute([$login]);
    $user = $stmt->fetch();

    if ($user && password_verify($pass, $user['pass'])) {
        $_SESSION['uid'] = $user['id'];
        $_SESSION['login'] = $login;
    } else {
        $_SESSION['auth_error'] = 'Неверный логин или пароль';
    }
    header('Location: index.php');
    exit();
}

// ========== ПОКАЗАТЬ ФОРМУ ==========
if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    $messages = array();

    // Ошибка авторизации
    if (isset($_SESSION['auth_error'])) {
        $messages[] = '<div class="error">' . $_SESSION['auth_error'] . '</div>';
        unset($_SESSION['auth_error']);
    }
    
    // Успешное сохранение и вывод паролей
    if (!empty($_COOKIE['save'])) {
        setcookie('save', '', 100000);
        $messages[] = '<div class="success">Данные анкеты успешно сохранены.</div>';
        
        // Показываем доступы только один раз после генерации
        if (!empty($_SESSION['generated_login'])) {
            $messages[] = '<div class="success" style="font-size: 18px; border-left-color: #fbc02d;">
                <strong>Сохраните ваши данные для входа:</strong><br>
                Логин: ' . $_SESSION['generated_login'] . '<br>
                Пароль: ' . $_SESSION['generated_pass'] . '
            </div>';
            unset($_SESSION['generated_login']);
            unset($_SESSION['generated_pass']);
        }
    }
    
    $errors = array();
    $has_errors = false;
    $fields = array('fio', 'phone', 'email', 'birth_date', 'gender', 'languages', 'bio', 'contract');
    
    foreach ($fields as $field) {
        $errors[$field] = !empty($_COOKIE[$field . '_error']);
        if ($errors[$field]) {
            $has_errors = true; // Фиксируем, что есть ошибки
            setcookie($field . '_error', '', 100000);
            $msg = isset($_COOKIE[$field . '_error_msg']) ? $_COOKIE[$field . '_error_msg'] : 'Ошибка в поле';
            $messages[] = '<div class="error">' . $msg . '</div>';
            setcookie($field . '_error_msg', '', 100000);
        }
    }
    
    $values = array();
    
    // Если пользователь авторизован И нет ошибок после POST, берем данные из БД
    if (!empty($_SESSION['uid']) && !$has_errors) {
        $stmt = $pdo->prepare("SELECT * FROM application WHERE id = ?");
        $stmt->execute([$_SESSION['uid']]);
        $user_data = $stmt->fetch();
        
        if ($user_data) {
            $values['fio'] = $user_data['fio'];
            $values['phone'] = $user_data['phone_number'];
            $values['email'] = $user_data['email'];
            $values['birth_date'] = $user_data['birth_date'];
            $values['gender'] = $user_data['sex'];
            $values['bio'] = $user_data['biography'];
            $values['contract'] = 1;
            
            $stmt = $pdo->prepare("SELECT l.lang_name FROM record_langs rl JOIN languages l ON rl.lang_id = l.lang_id WHERE rl.id = ?");
            $stmt->execute([$_SESSION['uid']]);
            $values['languages'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }
    } else {
        // Если не авторизован (или нужно показать ошибочный ввод), берем из кук (задача 4)
        $values['fio'] = $_COOKIE['fio_value'] ?? '';
        $values['phone'] = $_COOKIE['phone_value'] ?? '';
        $values['email'] = $_COOKIE['email_value'] ?? '';
        $values['birth_date'] = $_COOKIE['birth_date_value'] ?? '';
        $values['gender'] = $_COOKIE['gender_value'] ?? '';
        $values['bio'] = $_COOKIE['bio_value'] ?? '';
        $values['contract'] = $_COOKIE['contract_value'] ?? '';
        $values['languages'] = isset($_COOKIE['languages_value']) ? unserialize($_COOKIE['languages_value']) : array();
    }
    
    include('form.php');
}
// ========== ОБРАБОТАТЬ ДАННЫЕ АНКЕТЫ (POST) ==========
else if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_form'])) {
    $errors = FALSE;
    
    // ----- ВАЛИДАЦИЯ ВСЕХ ПОЛЕЙ (Из предыдущей задачи) -----
    // ФИО
    if (empty($_POST['fio']) || !preg_match('/^[a-zA-Zа-яА-ЯёЁ\s]{1,150}$/u', $_POST['fio'])) {
        setcookie('fio_error', '1', time() + 24 * 60 * 60);
        setcookie('fio_error_msg', 'ФИО должно содержать только буквы и пробелы (1-150 символов)', time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('fio_value', $_POST['fio'] ?? '', time() + 365 * 24 * 60 * 60);
    
    // Телефон
    if (empty($_POST['phone']) || !preg_match('/^[\d\s\-\+\(\)]{10,20}$/', $_POST['phone'])) {
        setcookie('phone_error', '1', time() + 24 * 60 * 60);
        setcookie('phone_error_msg', 'Телефон должен содержать 10-20 цифр и символов + - () пробелы', time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('phone_value', $_POST['phone'] ?? '', time() + 365 * 24 * 60 * 60);
    
    // Email
    if (empty($_POST['email']) || !preg_match('/^[a-zA-Z0-9._-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $_POST['email'])) {
        setcookie('email_error', '1', time() + 24 * 60 * 60);
        setcookie('email_error_msg', 'Введите корректный email адрес', time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('email_value', $_POST['email'] ?? '', time() + 365 * 24 * 60 * 60);
    
    // Дата рождения
    if (empty($_POST['birth_date'])) {
        setcookie('birth_date_error', '1', time() + 24 * 60 * 60);
        setcookie('birth_date_error_msg', 'Укажите дату рождения', time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('birth_date_value', $_POST['birth_date'] ?? '', time() + 365 * 24 * 60 * 60);
    
    // Пол
    if (empty($_POST['gender']) || !in_array($_POST['gender'], array('male', 'female'))) {
        setcookie('gender_error', '1', time() + 24 * 60 * 60);
        setcookie('gender_error_msg', 'Выберите пол', time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('gender_value', $_POST['gender'] ?? '', time() + 365 * 24 * 60 * 60);
    
    // Языки
    $allowed_languages = array('Pascal', 'C', 'C++', 'JavaScript', 'PHP', 'Python', 'Java', 'Haskell', 'Clojure', 'Prolog', 'Scala', 'Go');
    if (empty($_POST['languages']) || !is_array($_POST['languages'])) {
        setcookie('languages_error', '1', time() + 24 * 60 * 60);
        setcookie('languages_error_msg', 'Выберите хотя бы один язык', time() + 24 * 60 * 60);
        $errors = TRUE;
    } else {
        foreach ($_POST['languages'] as $lang) {
            if (!in_array($lang, $allowed_languages)) {
                setcookie('languages_error', '1', time() + 24 * 60 * 60);
                setcookie('languages_error_msg', 'Недопустимый язык', time() + 24 * 60 * 60);
                $errors = TRUE;
                break;
            }
        }
    }
    setcookie('languages_value', isset($_POST['languages']) ? serialize($_POST['languages']) : '', time() + 365 * 24 * 60 * 60);
    
    // Биография
    if (!empty($_POST['bio']) && strlen($_POST['bio']) > 1000) {
        setcookie('bio_error', '1', time() + 24 * 60 * 60);
        setcookie('bio_error_msg', 'Биография не более 1000 символов', time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('bio_value', $_POST['bio'] ?? '', time() + 365 * 24 * 60 * 60);
    
    // Контракт
    if (empty($_POST['contract'])) {
        setcookie('contract_error', '1', time() + 24 * 60 * 60);
        setcookie('contract_error_msg', 'Согласитесь с контрактом', time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('contract_value', $_POST['contract'] ?? '', time() + 365 * 24 * 60 * 60);
    
    // ----- РЕШЕНИЕ И СОХРАНЕНИЕ -----
    if ($errors) {
        header('Location: index.php');
        exit();
    }
    else {
        // УДАЛЯЕМ ОШИБКИ
        $fields = array('fio', 'phone', 'email', 'birth_date', 'gender', 'languages', 'bio', 'contract');
        foreach ($fields as $field) {
            setcookie($field . '_error', '', 100000);
            setcookie($field . '_error_msg', '', 100000);
        }
        
        $fio = $_POST['fio'];
        $phone = $_POST['phone'];
        $email = $_POST['email'];
        $birth_date = $_POST['birth_date'];
        $gender = $_POST['gender'];
        $languages = $_POST['languages'];
        $bio = $_POST['bio'] ?? '';
        
        if (!empty($_SESSION['uid'])) {
            // ОБНОВЛЕНИЕ СУЩЕСТВУЮЩЕЙ ЗАЯВКИ
            $stmt = $pdo->prepare("UPDATE application SET fio=?, phone_number=?, email=?, birth_date=?, sex=?, biography=? WHERE id=?");
            $stmt->execute([$fio, $phone, $email, $birth_date, $gender, $bio, $_SESSION['uid']]);
            
            // Удаляем старые связи языков
            $stmt = $pdo->prepare("DELETE FROM record_langs WHERE id=?");
            $stmt->execute([$_SESSION['uid']]);
            $application_id = $_SESSION['uid'];
        } else {
            // НОВАЯ ЗАЯВКА - ГЕНЕРАЦИЯ ЛОГИНА И ПАРОЛЯ
            $login = 'user' . rand(100000, 999999);
            $pass = rand(100000, 999999);
            $pass_hash = password_hash($pass, PASSWORD_DEFAULT);
            
            $stmt = $pdo->prepare("INSERT INTO application (fio, phone_number, email, birth_date, sex, biography, login, pass) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$fio, $phone, $email, $birth_date, $gender, $bio, $login, $pass_hash]);
            $application_id = $pdo->lastInsertId();
            
            // Сохраняем логин/пароль в сессии для одноразового отображения
            $_SESSION['generated_login'] = $login;
            $_SESSION['generated_pass'] = $pass;
            
            // Сразу же авторизуем пользователя
            $_SESSION['uid'] = $application_id;
            $_SESSION['login'] = $login;
        }
        
        // Вставляем выбранные языки заново
        foreach ($languages as $lang) {
            $stmt = $pdo->prepare("SELECT lang_id FROM languages WHERE lang_name = ?");
            $stmt->execute([$lang]);
            $lang_id = $stmt->fetchColumn();
            
            if ($lang_id) {
                $stmt = $pdo->prepare("INSERT INTO record_langs (id, lang_id) VALUES (?, ?)");
                $stmt->execute([$application_id, $lang_id]);
            }
        }
        
        setcookie('save', '1');
        header('Location: index.php');
        exit();
    }
}
?>