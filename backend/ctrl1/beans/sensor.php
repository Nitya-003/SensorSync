<?php
class Sensor {
    public static function fetchMetadata($sensor_unique_id, $sensor_instance_id) {
        // Bring in the PostgreSQL database connection established in db_config.php
        global $pdo; 

        try {
            // Check if $pdo exists, just in case of inclusion order issues
            if (!$pdo) {
                throw new Exception("Database connection not found.");
            }

            // Query your local PostgreSQL tables directly
            // We join sensor_metadata and kit_sensors to verify both IDs exist together
            $stmt = $pdo->prepare("
                SELECT sm.*, ks.sensor_instance_id, ks.local_index
                FROM sensor_metadata sm
                JOIN kit_sensors ks ON sm.sensor_id = ks.sensor_id
                WHERE ks.sensor_id = :sensor_id 
                  AND ks.sensor_instance_id = :instance_id
            ");

            $stmt->execute([
                ':sensor_id'   => $sensor_unique_id,
                ':instance_id' => $sensor_instance_id
            ]);

            // Fetch the single matching row as an associative array
            $data = $stmt->fetch(PDO::FETCH_ASSOC);

            // If no data was found, throw your 404 error
            if (!$data) {
                // Notice we removed the Supabase variables here and replaced them with local context
                ErrorHandler::handle(
                    "LDNPL404", 
                    "Sensor metadata not found for UUID: $sensor_unique_id, Instance: $sensor_instance_id", 
                    "PostgreSQL_Local", 
                    "N/A", 
                    "sensor_metadata", 
                    $sensor_unique_id, 
                    $sensor_instance_id, 
                    "Database Lookup Failed"
                );
                
                Authenticator::send_response(404, [
                    "success" => false,
                    "error_code" => "LDNPL404", 
                    "message" => "Sensor metadata not found in local PostgreSQL database."
                ]);
                exit; // Stop execution if metadata is missing
            }

            // Return the metadata array perfectly formatted
            return $data;

        } catch (PDOException $e) {
            // Catch strict SQL errors (like wrong column names)
            error_log("Sensor fetchMetadata SQL Error: " . $e->getMessage());
            Authenticator::send_response(500, [
                "success" => false,
                "message" => "Database query failed while fetching sensor metadata."
            ]);
            exit;
        } catch (Exception $e) {
            // Catch general errors (like missing PDO)
            error_log("Sensor fetchMetadata General Error: " . $e->getMessage());
            Authenticator::send_response(500, [
                "success" => false,
                "message" => "Internal server error in Sensor class."
            ]);
            exit;
        }
    }
}
?>