<?php
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Karachi');

$doctors = [
    [
        'id' => 'dr-sana',
        'name' => 'Dr. Sana Ahmed',
        'specialty' => 'Family Medicine',
        'initials' => 'SA',
        'description' => 'Everyday health support for adults and families.'
    ],
    [
        'id' => 'dr-omar',
        'name' => 'Dr. Omar Khan',
        'specialty' => 'Pediatrics',
        'initials' => 'OK',
        'description' => 'Kind, thoughtful care for children and young people.'
    ],
    [
        'id' => 'dr-meera',
        'name' => 'Dr. Meera Shah',
        'specialty' => 'General Medicine',
        'initials' => 'MS',
        'description' => 'Helpful advice and check-ups to keep you well.'
    ]
];

$times = ['09:00 AM', '09:30 AM', '10:00 AM', '10:30 AM', '11:00 AM', '11:30 AM', '01:00 PM', '01:30 PM', '02:00 PM', '02:30 PM', '03:00 PM', '03:30 PM'];
$dataFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'carepoint-appointments-' . substr(hash('sha256', __DIR__), 0, 16) . '.json';

function sendJson($data, $status = 200)
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function validDate($date)
{
    if (!is_string($date)) {
        return false;
    }
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
}

function readAppointments($file)
{
    if (!file_exists($file)) {
        return [];
    }

    $content = file_get_contents($file);
    if ($content === false) {
        return false;
    }

    $appointments = json_decode($content, true);
    return is_array($appointments) ? $appointments : false;
}

function findDoctor($doctors, $doctorId)
{
    foreach ($doctors as $doctor) {
        if ($doctor['id'] === $doctorId) {
            return $doctor;
        }
    }
    return null;
}

function doctorName($doctors, $doctorId)
{
    $doctor = findDoctor($doctors, $doctorId);
    return $doctor ? $doctor['name'] : 'Unknown doctor';
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $action = isset($_GET['action']) ? $_GET['action'] : '';

    if ($action === 'doctors') {
        sendJson(['doctors' => $doctors]);
    }

    if ($action === 'slots' || $action === 'schedule') {
        $doctorId = isset($_GET['doctor_id']) ? $_GET['doctor_id'] : '';
        $date = isset($_GET['date']) ? $_GET['date'] : '';

        if (!findDoctor($doctors, $doctorId) || !validDate($date)) {
            sendJson(['error' => 'Choose a valid doctor and date.'], 400);
        }

        $appointments = readAppointments($dataFile);
        if ($appointments === false) {
            sendJson(['error' => 'Appointment records could not be read. Please contact the clinic.'], 500);
        }
        $dayAppointments = array_values(array_filter($appointments, function ($appointment) use ($doctorId, $date) {
            return $appointment['doctor_id'] === $doctorId && $appointment['date'] === $date;
        }));

        if ($action === 'schedule') {
            usort($dayAppointments, function ($first, $second) use ($times) {
                return array_search($first['time'], $times, true) <=> array_search($second['time'], $times, true);
            });
            foreach ($dayAppointments as &$appointment) {
                $appointment['doctor_name'] = doctorName($doctors, $appointment['doctor_id']);
            }
            unset($appointment);
            sendJson(['appointments' => $dayAppointments]);
        }

        $bookedTimes = array_column($dayAppointments, 'time');
        $slots = [];
        foreach ($times as $time) {
            $slots[] = ['time' => $time, 'booked' => in_array($time, $bookedTimes, true)];
        }
        sendJson(['slots' => $slots]);
    }

    if ($action === 'history') {
        $phone = isset($_GET['phone']) ? trim($_GET['phone']) : '';
        if ($phone === '' || strlen($phone) > 20) {
            sendJson(['error' => 'Enter a valid phone number.'], 400);
        }

        $appointments = readAppointments($dataFile);
        if ($appointments === false) {
            sendJson(['error' => 'Appointment records could not be read. Please contact the clinic.'], 500);
        }
        $history = array_values(array_filter($appointments, function ($appointment) use ($phone) {
            return $appointment['patient_phone'] === $phone;
        }));
        usort($history, function ($first, $second) {
            return strcmp($second['date'] . $second['time'], $first['date'] . $first['time']);
        });
        foreach ($history as &$appointment) {
            $appointment['doctor_name'] = doctorName($doctors, $appointment['doctor_id']);
        }
        unset($appointment);
        sendJson(['appointments' => $history]);
    }

    sendJson(['error' => 'Unknown request.'], 400);
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        sendJson(['error' => 'Invalid appointment details.'], 400);
    }

    $name = isset($input['patient_name']) ? trim($input['patient_name']) : '';
    $phone = isset($input['patient_phone']) ? trim($input['patient_phone']) : '';
    $doctorId = isset($input['doctor_id']) ? $input['doctor_id'] : '';
    $date = isset($input['appointment_date']) ? $input['appointment_date'] : '';
    $time = isset($input['appointment_time']) ? $input['appointment_time'] : '';

    if ($name === '' || strlen($name) > 80 || !preg_match('/^[\p{L}\p{M} .\'-]+$/u', $name)) {
        sendJson(['error' => 'Enter a valid name (up to 80 characters).'], 400);
    }
    if ($phone === '' || strlen($phone) > 20 || !preg_match('/^[0-9+() .-]{5,20}$/', $phone)) {
        sendJson(['error' => 'Enter a valid phone number.'], 400);
    }
    if (!findDoctor($doctors, $doctorId) || !validDate($date) || $date < date('Y-m-d') || !in_array($time, $times, true)) {
        sendJson(['error' => 'Choose a valid doctor, future date, and appointment time.'], 400);
    }

    $file = fopen($dataFile, 'c+');
    if ($file === false) {
        sendJson(['error' => 'Could not save your appointment. Check that the project folder is writable.'], 500);
    }

    if (!flock($file, LOCK_EX)) {
        fclose($file);
        sendJson(['error' => 'Could not save your appointment. Please try again.'], 500);
    }

    rewind($file);
    $stored = stream_get_contents($file);
    $appointments = $stored === '' ? [] : json_decode($stored, true);
    if (!is_array($appointments)) {
        flock($file, LOCK_UN);
        fclose($file);
        sendJson(['error' => 'Appointment records could not be read. Please contact the clinic.'], 500);
    }

    foreach ($appointments as $appointment) {
        if ($appointment['doctor_id'] === $doctorId && $appointment['date'] === $date && $appointment['time'] === $time) {
            flock($file, LOCK_UN);
            fclose($file);
            sendJson(['error' => 'That time was just booked. Please choose another slot.'], 409);
        }
    }

    $appointments[] = [
        'patient_name' => $name,
        'patient_phone' => $phone,
        'doctor_id' => $doctorId,
        'date' => $date,
        'time' => $time
    ];

    $json = json_encode($appointments, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        flock($file, LOCK_UN);
        fclose($file);
        sendJson(['error' => 'Appointment details could not be saved.'], 500);
    }
    rewind($file);
    if (!ftruncate($file, 0) || fwrite($file, $json) !== strlen($json)) {
        flock($file, LOCK_UN);
        fclose($file);
        sendJson(['error' => 'Could not save your appointment. Please check folder permissions.'], 500);
    }

    fflush($file);
    flock($file, LOCK_UN);
    fclose($file);
    sendJson(['message' => 'Your appointment has been booked. We look forward to seeing you.']);
}

sendJson(['error' => 'Method not allowed.'], 405);