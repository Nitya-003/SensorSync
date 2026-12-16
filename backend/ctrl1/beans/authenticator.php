<?php
class Authenticator {
    public static function enforceHTTPS() {
        if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] !== 'on') {
            ErrorHandler::handle("LDNPL105", "Data sent over HTTP instead of HTTPS", $GLOBALS['supabase_audit_url'], $GLOBALS['supabase_api_key'], "Data_Main", "", "", ["description" => "Attempted HTTP"]);
            self::send_response(403, ["error_code" => "LDNPL105", "message" => "HTTPS Required"]);
        }
    }

    public static function checkpayload($payload) {
        if (empty($payload)) {
            ErrorHandler::handle("LDNPL107", "Empty payload received", $GLOBALS['supabase_audit_url'], $GLOBALS['supabase_api_key'], "Data_Main", "", "", ["description" => "Empty payload"]);
            self::send_response(400, ["error_code" => "LDNPL107", "message" => "Empty payload received"]);
        }
       // echo("Payload:" . $payload); // Debug log
    }
    public static function checkSecret($secret_key) {
        global $valid_secret;
        
        //error_log("POSTDATA:" .print_r($_POST, true));
        /*echo ("Secret_key is : " .$secret_key);
        echo ("Valid Secret: " .$valid_secret);
        echo("Secret Length: " .strlen($secret_key));
        echo("Valid Secret Length: " .strlen($valid_secret));*/
        //error_log('SECRET_RAW=[' . $_POST['secret'] . ']');
        //error_log('LEN=' . strlen($_POST['secret']));
        //error_log('EXPECTED_LEN=' . strlen($valid_secret));
        //echo "Received secret: [ ".$secret. "]"; // Debug log

        if (!isset($secret_key) || $secret_key !== $valid_secret) {
            ErrorHandler::handle("LDNPL106", "Invalid Secret Key", $GLOBALS['supabase_audit_url'], $GLOBALS['supabase_api_key'], "Data_Main", "", "", ["description" => "Invalid secret: $secret_key"]);
            self::send_response(403, ["error_code" => "LDNPL106", "message" => "Invalid Secret Key"]);
        }
    }
    public static function send_response($status, $data = []) {
        http_response_code($status);
        echo json_encode($data);
        exit();
    }



}
?>
