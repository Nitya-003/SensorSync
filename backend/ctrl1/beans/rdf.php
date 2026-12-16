<?php

require_once __DIR__ . '/EasyRdf/Exception.php';
require_once __DIR__ . '/EasyRdf/Utils.php';
require_once __DIR__ . '/EasyRdf/RdfNamespace.php';
require_once __DIR__ . '/EasyRdf/Literal.php';
require_once __DIR__ . '/EasyRdf/Resource.php';
require_once __DIR__ . '/EasyRdf/TypeMapper.php';
require_once __DIR__ . '/EasyRdf/Graph.php';
require_once __DIR__ . '/EasyRdf/Serialiser.php';
require_once __DIR__ . '/EasyRdf/Serialiser/Turtle.php';
require_once __DIR__ . '/EasyRdf/Format.php';

use EasyRdf\Graph;
use EasyRdf\RdfNamespace;

/**
 * ============================================================================================
 * RDFGenerator — rewritten strictly against the NEW ER diagram fields (and only those fields):
 *
 *   SYSTEM 1──* COMPONENT 1──1 COMPONENT_METADATA
 *   SYSTEM 1──* SENSOR    1──1 SENSOR_METADATA
 *   SYSTEM 1──* OBSERVATION_RESULT *──1 SENSOR
 *   SENSOR 1──* CALIBRATION
 *
 * Every field below, and its predicate, is taken directly from the diagram. Nothing that was
 * in the previous version but is NOT in this diagram was carried over (no board_id, no
 * sensor_instance_id, no sidf:* properties, no voltage/power/dataFormat, no min/max
 * temperature/humidity ranges, no PTB CalibrationProcess/Instrument/MeasurementResult classes).
 *
 * ------------------------------------------------------------------------------------------
 * FIELD → PREDICATE MAP (copied straight from the diagram)
 * ------------------------------------------------------------------------------------------
 * SYSTEM
 *   system_id              dct:identifier            (also the URI key)
 *   deployed_on_platform   ssn:deployedOnPlatform
 *   registration_time      time:inXSDDateTime
 *   label                  rdfs:label
 *   mode                   iot:mode
 *   firmware_version       iot:firmwareVersion
 *
 * COMPONENT
 *   component_id           dct:identifier            (also the URI key)
 *   system_id              dct:identifier             [literal FK value, see NOTE 1]
 *   component_model        iot:componentModel
 *   label                  rdfs:label
 *
 * COMPONENT_METADATA
 *   component_model        iot:componentModel        (also the URI key — this is its PK)
 *   component_id           iot:describesComponent     [explicit predicate in diagram — used
 *                                                       as the resource link back to COMPONENT]
 *   component_type         iot:componentType
 *   operating_range        ssn:hasOperatingRange
 *   measurement_range      ssn:MeasurementRange
 *   accuracy                ssn:Accuracy
 *   resolution              ssn:Resolution
 *   precision               ssn:Precision
 *   manufacturer            dct:manufacturer
 *   interface_type          iot:interfaceType
 *   sampling_rate           iot:samplingRate           (xsd:decimal)
 *
 * SENSOR
 *   sensor_id               dct:identifier             (also the URI key)
 *   system_id               dct:identifier              [literal FK value, see NOTE 1]
 *   sensor_Model            iot:sensorModel
 *   calibration_id          dccs:identifier             [literal FK value, see NOTE 1]
 *   label                    rdfs:label
 *   observed_property        sosa:observes
 *
 * SENSOR_METADATA
 *   sensor_Model             iot:sensorModel            (also the URI key — this is its PK)
 *   sensor_id                 dct:identifier              [literal FK value, see NOTE 1]
 *   sensor_type                iot:sensorType
 *   operating_range            ssn:hasOperatingRange
 *   measurement_range          ssn:MeasurementRange
 *   accuracy                    ssn:Accuracy
 *   resolution                  ssn:Resolution
 *   precision                   ssn:Precision
 *   manufacturer                 dct:manufacturer
 *   interface_type                iot:interfaceType
 *   sampling_rate                 iot:samplingRate       (xsd:decimal)
 *
 * OBSERVATION_RESULT
 *   observation_id            dct:identifier             (also the URI key)
 *   system_id                  iot:generatedBySystem      (resource link to SYSTEM)
 *   sensor_id                   sosa:madeBySensor          (resource link to SENSOR)
 *   sensor_type                  sosa:observedProperty     [literal — see NOTE 2]
 *   observed_property             sosa:observedProperty    [literal — see NOTE 2]
 *   feature_of_interest            sosa:hasFeatureOfInterest
 *   result_time                    sosa:resultTime         (xsd:dateTime)
 *   latitude                        geo:lat                (xsd:decimal)
 *   longitude                       geo:long               (xsd:decimal)
 *   numeric_value                    qudt:numericValue      (xsd:decimal)
 *   unit                              qudt:unit
 *   quantity_kind                     qudt:hasQuantityKind
 *
 * CALIBRATION
 *   calibration_id                  dccs:identifier         (also the URI key)
 *   sensor_id                        dccs:calibrationObject  (resource link to SENSOR)
 *   sensor_type                       iot:sensorType         [see NOTE 3 — corrected]
 *   performance_date                   dccs:performanceDate  (xsd:dateTime)
 *   performance_location                 dccs:performanceLocation
 *   latitude                              geo:lat            (xsd:decimal)
 *   longitude                             geo:long           (xsd:decimal)
 *   reference_standard                     dccs:reference
 *   calibration_method                      dccs:usedMethod
 *   standard_measurement_uncertainty         d-si:standardUncertainty  (xsd:decimal)
 *   coverage_factor                           iot:coverageFactor       (xsd:decimal)
 *   expanded_measurement_uncertainty           d-si:expandedUncertainty (xsd:decimal)
 *   distribution                                iot:distribution
 *   calibration_status                           iot:calibrationStatus
 *
 * ------------------------------------------------------------------------------------------
 * NOTES / EXPLICIT ASSUMPTIONS (flagged, not silently made — see Rule "don't silently assume")
 * ------------------------------------------------------------------------------------------
 * NOTE 1 — Several FK rows in the diagram (e.g. COMPONENT.system_id, SENSOR.system_id,
 *   SENSOR.calibration_id, SENSOR_METADATA.sensor_id) are annotated with the SAME predicate
 *   as the parent's own PK (dct:identifier / dccs:identifier), not with a distinct relational
 *   predicate. Taken 100% literally that would leave the graph disconnected (an identifier
 *   literal is not a link). So, in addition to emitting that literal exactly as shown, this
 *   file also adds ONE structural resource-link per relationship so the graph is actually
 *   traversable:
 *     SYSTEM  --ssn:hasSubSystem-->  COMPONENT   (assumption — no predicate labelled on the
 *                                                  diagram's connecting line)
 *     SYSTEM  --ssn:hasSubSystem-->  SENSOR      (assumption, same reasoning)
 *     SENSOR  --iot:hasCalibration--> CALIBRATION (assumption, reuses the pre-existing
 *                                                   project predicate from the prior version)
 *     SENSOR_METADATA --iot:describesSensor--> SENSOR (assumption, added BY ANALOGY with the
 *                                                   diagram's own explicit
 *                                                   COMPONENT_METADATA.component_id →
 *                                                   iot:describesComponent row, for symmetry)
 *   These four links are the only additions beyond literally-listed fields, and are called
 *   out here rather than folded in silently.
 *
 * NOTE 2 — OBSERVATION_RESULT.sensor_type and OBSERVATION_RESULT.observed_property are BOTH
 *   mapped to sosa:observedProperty in the diagram (sensor_type's example is "BME280", a
 *   sensor model, which is an odd fit for "observed property" — but this is what the diagram
 *   states literally, so both are emitted as sosa:observedProperty literals, unmodified).
 *
 * NOTE 3 — CALIBRATION.sensor_type is mapped to "sosa:Sensor" in the diagram. sosa:Sensor is
 *   an RDF *class* (used with rdf:type), not a data property — using it as a predicate for a
 *   literal like "BME280" would emit invalid/meaningless RDF. Two things are done instead:
 *     (a) the linked sensor resource is asserted as rdf:type sosa:Sensor (the technically
 *         correct use of that term, and something that's true anyway), and
 *     (b) the literal value itself is preserved by reusing iot:sensorType — the SAME predicate
 *         the diagram already uses for the identical "sensor_type" field on SENSOR_METADATA —
 *         so no data is dropped and no invalid triple is produced.
 *
 * ------------------------------------------------------------------------------------------
 * CALLER-FACING CHANGE — signatures are NOT backward compatible with the previous version.
 * They now take associative arrays keyed exactly like the tables above, because that's the
 * only way to stay faithful to "these fields only" without smuggling legacy parameters back
 * in. Any existing caller (master.php, calibration.php, etc.) will need to be updated to
 * build these arrays — happy to do that rewrite too if you share those files.
 * ============================================================================================
 */
class RDFGenerator {

    // ---------------------------------------------------------------------------------------
    // Generic helpers
    // ---------------------------------------------------------------------------------------

    private static function toXsdDateTime($value) {
        if ($value === null || $value === '') return null;
        $ts = strtotime($value);
        if ($ts === false) return null;
        return date('Y-m-d\TH:i:s', $ts);
    }

    private static function addIfPresent($graph, $uri, $predicate, $value, $datatype = null) {
        if ($value === null) return;
        $str = trim((string)$value);
        if ($str === '') return;
        $graph->addLiteral($uri, $predicate, $str, null, $datatype);
    }

    private static function isNumeric($value) {
        return $value !== null && $value !== '' && is_numeric($value);
    }

    /** URL-safe fragment for building URIs out of arbitrary field values (models, labels...). */
    private static function uriSafe($value) {
        return rawurlencode((string)$value);
    }

    /**
     * Registers every namespace used across the file. d-si is the D-SI (Digital System of
     * Units, PTB) vocabulary the diagram references for standard_measurement_uncertainty /
     * expanded_measurement_uncertainty — the diagram gives only the "d-si:" prefix, not an
     * IRI, so the standard PTB D-SI namespace is used here (flagged as an assumption).
     */
    private static function registerNamespaces() {
        RdfNamespace::set('dct',   'http://purl.org/dc/terms/');
        RdfNamespace::set('ssn',   'http://www.w3.org/ns/ssn/');
        RdfNamespace::set('sosa',  'http://www.w3.org/ns/sosa/');
        RdfNamespace::set('iot',   'http://example.org/ns/iot#');
        RdfNamespace::set('rdfs',  'http://www.w3.org/2000/01/rdf-schema#');
        RdfNamespace::set('time',  'http://www.w3.org/2006/time#');
        RdfNamespace::set('geo',   'http://www.w3.org/2003/01/geo/wgs84_pos#');
        RdfNamespace::set('qudt',  'http://qudt.org/schema/qudt/');
        RdfNamespace::set('unit',  'http://qudt.org/vocab/unit/');
        RdfNamespace::set('dccs',  'https://ptb.de/dccs/');
        RdfNamespace::set('d-si',  'https://ptb.de/si/'); // assumption — see docblock above
        RdfNamespace::set('xsd',   'http://www.w3.org/2001/XMLSchema#');
    }

    /** Writes a Turtle graph to /rdf_exports and returns [ttl, download_url]. */
    private static function saveTurtle($graph, $filenamePrefix) {
        $rdf_metadata = $graph->serialise('turtle');

        $timestamp = time();
        $exportsDir = __DIR__ . '/../rdf_exports';
        if (!is_dir($exportsDir)) mkdir($exportsDir, 0777, true);
        $ttl_filename = "$exportsDir/{$filenamePrefix}_$timestamp.ttl";
        file_put_contents($ttl_filename, $rdf_metadata);

        $download_url = "https://lostdevs.io/rdf_exports/{$filenamePrefix}_$timestamp.ttl";
        return [$rdf_metadata, $download_url];
    }

    // ---------------------------------------------------------------------------------------
    // SYSTEM
    // ---------------------------------------------------------------------------------------

    /**
     * @param array $system Keys: system_id, deployed_on_platform, registration_time, label,
     *                       mode, firmware_version. Only system_id is required.
     * @return string the minted SYSTEM URI
     */
    private static function addSystem($graph, array $system) {
        $uri = "urn:iot:system:" . self::uriSafe($system['system_id']);
        $graph->addResource($uri, 'rdf:type', 'ssn:System');
        $graph->addLiteral($uri, 'dct:identifier', $system['system_id']);
        self::addIfPresent($graph, $uri, 'ssn:deployedOnPlatform', $system['deployed_on_platform'] ?? null);
        $regTime = self::toXsdDateTime($system['registration_time'] ?? null);
        if ($regTime !== null) {
            $graph->addLiteral($uri, 'time:inXSDDateTime', $regTime, null, 'xsd:dateTime');
        }
        self::addIfPresent($graph, $uri, 'rdfs:label', $system['label'] ?? null);
        self::addIfPresent($graph, $uri, 'iot:mode', $system['mode'] ?? null);
        self::addIfPresent($graph, $uri, 'iot:firmwareVersion', $system['firmware_version'] ?? null);
        return $uri;
    }

    // ---------------------------------------------------------------------------------------
    // COMPONENT + COMPONENT_METADATA
    // ---------------------------------------------------------------------------------------

    /**
     * @param array      $component Keys: component_id, system_id, component_model, label.
     *                               component_id is required.
     * @param array|null $metadata  Keys: component_model, component_id, component_type,
     *                               operating_range, measurement_range, accuracy, resolution,
     *                               precision, manufacturer, interface_type, sampling_rate.
     * @param string|null $systemUri
     * @return string the minted COMPONENT URI
     */
    private static function addComponent($graph, array $component, $metadata, $systemUri) {
        $uri = "urn:iot:component:" . self::uriSafe($component['component_id']);
        $graph->addResource($uri, 'rdf:type', 'iot:Component');
        $graph->addLiteral($uri, 'dct:identifier', $component['component_id']);
        self::addIfPresent($graph, $uri, 'dct:identifier', $component['system_id'] ?? null); // NOTE 1
        self::addIfPresent($graph, $uri, 'iot:componentModel', $component['component_model'] ?? null);
        self::addIfPresent($graph, $uri, 'rdfs:label', $component['label'] ?? null);

        if ($systemUri !== null) {
            $graph->addResource($systemUri, 'ssn:hasSubSystem', $uri); // NOTE 1 (assumption)
        }

        if (is_array($metadata) && !empty($metadata['component_model'])) {
            $metaUri = "urn:iot:componentmetadata:" . self::uriSafe($metadata['component_model']);
            $graph->addResource($metaUri, 'rdf:type', 'iot:ComponentMetadata');
            $graph->addLiteral($metaUri, 'iot:componentModel', $metadata['component_model']);
            $graph->addResource($metaUri, 'iot:describesComponent', $uri); // explicit in diagram
            self::addIfPresent($graph, $metaUri, 'iot:componentType', $metadata['component_type'] ?? null);
            self::addIfPresent($graph, $metaUri, 'ssn:hasOperatingRange', $metadata['operating_range'] ?? null);
            self::addIfPresent($graph, $metaUri, 'ssn:MeasurementRange', $metadata['measurement_range'] ?? null);
            self::addIfPresent($graph, $metaUri, 'ssn:Accuracy', $metadata['accuracy'] ?? null);
            self::addIfPresent($graph, $metaUri, 'ssn:Resolution', $metadata['resolution'] ?? null);
            self::addIfPresent($graph, $metaUri, 'ssn:Precision', $metadata['precision'] ?? null);
            self::addIfPresent($graph, $metaUri, 'dct:manufacturer', $metadata['manufacturer'] ?? null);
            self::addIfPresent($graph, $metaUri, 'iot:interfaceType', $metadata['interface_type'] ?? null);
            self::addIfPresent($graph, $metaUri, 'iot:samplingRate', $metadata['sampling_rate'] ?? null, 'xsd:decimal');
        }

        return $uri;
    }

    // ---------------------------------------------------------------------------------------
    // SENSOR + SENSOR_METADATA
    // ---------------------------------------------------------------------------------------

    /**
     * @param array       $sensor     Keys: sensor_id, system_id, sensor_Model, calibration_id,
     *                                 label, observed_property. sensor_id is required.
     * @param array|null  $metadata   Keys: sensor_Model, sensor_id, sensor_type,
     *                                 operating_range, measurement_range, accuracy, resolution,
     *                                 precision, manufacturer, interface_type, sampling_rate.
     * @param string|null $systemUri
     * @param string|null $calibrationUri Resource URI of the sensor's (current) CALIBRATION,
     *                                      if already known — linked via iot:hasCalibration.
     * @return string the minted SENSOR URI
     */
    private static function addSensor($graph, array $sensor, $metadata, $systemUri, $calibrationUri = null) {
        $uri = "urn:iot:sensor:" . self::uriSafe($sensor['sensor_id']);
        $graph->addResource($uri, 'rdf:type', 'sosa:Sensor');
        $graph->addLiteral($uri, 'dct:identifier', $sensor['sensor_id']);
        self::addIfPresent($graph, $uri, 'dct:identifier', $sensor['system_id'] ?? null); // NOTE 1
        self::addIfPresent($graph, $uri, 'iot:sensorModel', $sensor['sensor_Model'] ?? null);
        self::addIfPresent($graph, $uri, 'dccs:identifier', $sensor['calibration_id'] ?? null); // NOTE 1
        self::addIfPresent($graph, $uri, 'rdfs:label', $sensor['label'] ?? null);
        self::addIfPresent($graph, $uri, 'sosa:observes', $sensor['observed_property'] ?? null);

        if ($systemUri !== null) {
            $graph->addResource($systemUri, 'ssn:hasSubSystem', $uri); // NOTE 1 (assumption)
        }
        if ($calibrationUri !== null) {
            $graph->addResource($uri, 'iot:hasCalibration', $calibrationUri); // NOTE 1 (assumption)
        }

        if (is_array($metadata) && !empty($metadata['sensor_Model'])) {
            $metaUri = "urn:iot:sensormetadata:" . self::uriSafe($metadata['sensor_Model']);
            $graph->addResource($metaUri, 'rdf:type', 'iot:SensorMetadata');
            $graph->addLiteral($metaUri, 'iot:sensorModel', $metadata['sensor_Model']);
            self::addIfPresent($graph, $metaUri, 'dct:identifier', $metadata['sensor_id'] ?? null); // literal per diagram
            $graph->addResource($metaUri, 'iot:describesSensor', $uri); // NOTE 1 (assumption, by analogy)
            self::addIfPresent($graph, $metaUri, 'iot:sensorType', $metadata['sensor_type'] ?? null);
            self::addIfPresent($graph, $metaUri, 'ssn:hasOperatingRange', $metadata['operating_range'] ?? null);
            self::addIfPresent($graph, $metaUri, 'ssn:MeasurementRange', $metadata['measurement_range'] ?? null);
            self::addIfPresent($graph, $metaUri, 'ssn:Accuracy', $metadata['accuracy'] ?? null);
            self::addIfPresent($graph, $metaUri, 'ssn:Resolution', $metadata['resolution'] ?? null);
            self::addIfPresent($graph, $metaUri, 'ssn:Precision', $metadata['precision'] ?? null);
            self::addIfPresent($graph, $metaUri, 'dct:manufacturer', $metadata['manufacturer'] ?? null);
            self::addIfPresent($graph, $metaUri, 'iot:interfaceType', $metadata['interface_type'] ?? null);
            self::addIfPresent($graph, $metaUri, 'iot:samplingRate', $metadata['sampling_rate'] ?? null, 'xsd:decimal');
        }

        return $uri;
    }

    // ---------------------------------------------------------------------------------------
    // OBSERVATION_RESULT
    // ---------------------------------------------------------------------------------------

    /**
     * @param array       $obs Keys: observation_id, sensor_type, observed_property,
     *                          feature_of_interest, result_time, latitude, longitude,
     *                          numeric_value, unit, quantity_kind. observation_id is required.
     * @param string|null $systemUri
     * @param string|null $sensorUri
     * @return string the minted OBSERVATION_RESULT URI
     */
    private static function addObservation($graph, array $obs, $systemUri, $sensorUri) {
        $uri = "urn:iot:observation:" . self::uriSafe($obs['observation_id']);
        $graph->addResource($uri, 'rdf:type', 'sosa:Observation');
        $graph->addLiteral($uri, 'dct:identifier', $obs['observation_id']);

        if ($systemUri !== null) {
            $graph->addResource($uri, 'iot:generatedBySystem', $systemUri);
        }
        if ($sensorUri !== null) {
            $graph->addResource($uri, 'sosa:madeBySensor', $sensorUri);
        }

        // NOTE 2 — both fields map to sosa:observedProperty in the diagram; both are emitted.
        self::addIfPresent($graph, $uri, 'sosa:observedProperty', $obs['sensor_type'] ?? null);
        self::addIfPresent($graph, $uri, 'sosa:observedProperty', $obs['observed_property'] ?? null);

        if (!empty($obs['feature_of_interest'])) {
            $foiUri = "urn:iot:foi:" . self::uriSafe($obs['feature_of_interest']);
            $graph->addResource($foiUri, 'rdf:type', 'sosa:FeatureOfInterest');
            $graph->addLiteral($foiUri, 'rdfs:label', $obs['feature_of_interest']);
            $graph->addResource($uri, 'sosa:hasFeatureOfInterest', $foiUri);
        }

        $resultTime = self::toXsdDateTime($obs['result_time'] ?? null);
        if ($resultTime !== null) {
            $graph->addLiteral($uri, 'sosa:resultTime', $resultTime, null, 'xsd:dateTime');
        }

        self::addIfPresent($graph, $uri, 'geo:lat', $obs['latitude'] ?? null, 'xsd:decimal');
        self::addIfPresent($graph, $uri, 'geo:long', $obs['longitude'] ?? null, 'xsd:decimal');
        self::addIfPresent($graph, $uri, 'qudt:numericValue', $obs['numeric_value'] ?? null, 'xsd:decimal');
        self::addIfPresent($graph, $uri, 'qudt:unit', $obs['unit'] ?? null);
        self::addIfPresent($graph, $uri, 'qudt:hasQuantityKind', $obs['quantity_kind'] ?? null);

        return $uri;
    }

    // ---------------------------------------------------------------------------------------
    // CALIBRATION
    // ---------------------------------------------------------------------------------------

    /**
     * @param array       $cal Keys: calibration_id, sensor_id, sensor_type, performance_date,
     *                          performance_location, latitude, longitude, reference_standard,
     *                          calibration_method, standard_measurement_uncertainty,
     *                          coverage_factor, expanded_measurement_uncertainty, distribution,
     *                          calibration_status. calibration_id is required.
     * @param string|null $sensorUri Resource URI of the SENSOR being calibrated.
     * @return string the minted CALIBRATION URI
     */
    private static function addCalibration($graph, array $cal, $sensorUri) {
        $uri = "urn:iot:calibration:" . self::uriSafe($cal['calibration_id']);
        $graph->addResource($uri, 'rdf:type', 'dccs:Calibration');
        $graph->addLiteral($uri, 'dccs:identifier', $cal['calibration_id']);

        if ($sensorUri !== null) {
            $graph->addResource($uri, 'dccs:calibrationObject', $sensorUri); // explicit in diagram
            $graph->addResource($sensorUri, 'rdf:type', 'sosa:Sensor'); // NOTE 3
        }
        self::addIfPresent($graph, $uri, 'iot:sensorType', $cal['sensor_type'] ?? null); // NOTE 3

        $perfDate = self::toXsdDateTime($cal['performance_date'] ?? null);
        if ($perfDate !== null) {
            $graph->addLiteral($uri, 'dccs:performanceDate', $perfDate, null, 'xsd:dateTime');
        }

        if (!empty($cal['performance_location']) || self::isNumeric($cal['latitude'] ?? null) || self::isNumeric($cal['longitude'] ?? null)) {
            $locUri = "$uri:location";
            $graph->addResource($locUri, 'rdf:type', 'dccs:PerformanceLocation');
            self::addIfPresent($graph, $locUri, 'rdfs:label', $cal['performance_location'] ?? null);
            self::addIfPresent($graph, $locUri, 'geo:lat', $cal['latitude'] ?? null, 'xsd:decimal');
            self::addIfPresent($graph, $locUri, 'geo:long', $cal['longitude'] ?? null, 'xsd:decimal');
            $graph->addResource($uri, 'dccs:performanceLocation', $locUri);
        }

        self::addIfPresent($graph, $uri, 'dccs:reference', $cal['reference_standard'] ?? null);
        self::addIfPresent($graph, $uri, 'dccs:usedMethod', $cal['calibration_method'] ?? null);
        self::addIfPresent($graph, $uri, 'd-si:standardUncertainty', $cal['standard_measurement_uncertainty'] ?? null, 'xsd:decimal');
        self::addIfPresent($graph, $uri, 'iot:coverageFactor', $cal['coverage_factor'] ?? null, 'xsd:decimal');
        self::addIfPresent($graph, $uri, 'd-si:expandedUncertainty', $cal['expanded_measurement_uncertainty'] ?? null, 'xsd:decimal');
        self::addIfPresent($graph, $uri, 'iot:distribution', $cal['distribution'] ?? null);
        self::addIfPresent($graph, $uri, 'iot:calibrationStatus', $cal['calibration_status'] ?? null);

        return $uri;
    }

    // ---------------------------------------------------------------------------------------
    // PUBLIC ENTRY POINTS
    // ---------------------------------------------------------------------------------------

    /**
     * Builds the SYSTEM (+ optional COMPONENTs), SENSOR, and one OBSERVATION_RESULT, and
     * serialises them to Turtle. Call once per observation/reading.
     *
     * @param array      $system      SYSTEM fields (see docblock). system_id required.
     * @param array      $sensor      SENSOR fields (see docblock). sensor_id required.
     * @param array|null $sensorMeta  SENSOR_METADATA fields, or null to omit.
     * @param array      $observation OBSERVATION_RESULT fields. observation_id required.
     * @param array|null $components  Optional list of ['component' => [...], 'metadata' => [...]|null]
     * @return array [turtle_string, download_url]
     */
    public static function generate(array $system, array $sensor, $sensorMeta, array $observation, $components = null) {
        self::registerNamespaces();
        $graph = new Graph();

        $systemUri = self::addSystem($graph, $system);

        if (is_array($components)) {
            foreach ($components as $entry) {
                if (empty($entry['component'])) continue;
                self::addComponent($graph, $entry['component'], $entry['metadata'] ?? null, $systemUri);
            }
        }

        $calibrationUri = !empty($sensor['calibration_id'])
            ? "urn:iot:calibration:" . self::uriSafe($sensor['calibration_id'])
            : null;
        $sensorUri = self::addSensor($graph, $sensor, $sensorMeta, $systemUri, $calibrationUri);

        self::addObservation($graph, $observation, $systemUri, $sensorUri);

        return self::saveTurtle($graph, "Observation_" . self::uriSafe($observation['observation_id']));
    }

    /**
     * Builds a SENSOR node plus a CALIBRATION record and serialises them to Turtle.
     *
     * @param array      $sensor SENSOR fields. sensor_id required.
     * @param array      $cal    CALIBRATION fields. calibration_id required.
     * @param array|null $sensorMeta Optional SENSOR_METADATA fields.
     * @return array [turtle_string, download_url]
     */
    public static function generateCalibration(array $sensor, array $cal, $sensorMeta = null) {
        self::registerNamespaces();
        $graph = new Graph();

        $sensorUri = self::addSensor($graph, $sensor, $sensorMeta, null, null);
        self::addCalibration($graph, $cal, $sensorUri);

        return self::saveTurtle($graph, "Calibration_" . self::uriSafe($cal['calibration_id']));
    }

    /**
     * JSON-LD variant of the CALIBRATION record, using ONLY the predicates the diagram
     * specifies for CALIBRATION (dccs:/d-si:/geo:/iot:) — unlike the previous version, this
     * does NOT introduce PTB DCCS classes (CalibrationProcess, Instrument, MeasurementResult,
     * etc.) since none of those appear in the new diagram.
     *
     * @param array      $sensor SENSOR fields. sensor_id required.
     * @param array      $cal    CALIBRATION fields. calibration_id required.
     * @return array JSON-LD document (@context + @graph)
     */
    public static function generateDCCS(array $sensor, array $cal) {
        $sensorUri = "urn:iot:sensor:" . self::uriSafe($sensor['sensor_id']);
        $calUri = "urn:iot:calibration:" . self::uriSafe($cal['calibration_id']);

        $calNode = [
            '@id' => $calUri,
            '@type' => 'dccs:Calibration',
            'dccs:identifier' => $cal['calibration_id'],
            'dccs:calibrationObject' => ['@id' => $sensorUri],
        ];
        if (!empty($cal['sensor_type'])) $calNode['iot:sensorType'] = $cal['sensor_type']; // NOTE 3
        $perfDate = self::toXsdDateTime($cal['performance_date'] ?? null);
        if ($perfDate !== null) {
            $calNode['dccs:performanceDate'] = ['@value' => $perfDate, '@type' => 'xsd:dateTime'];
        }
        if (!empty($cal['performance_location']) || self::isNumeric($cal['latitude'] ?? null) || self::isNumeric($cal['longitude'] ?? null)) {
            $locUri = "$calUri:location";
            $calNode['dccs:performanceLocation'] = ['@id' => $locUri];
        }
        if (!empty($cal['reference_standard'])) $calNode['dccs:reference'] = $cal['reference_standard'];
        if (!empty($cal['calibration_method'])) $calNode['dccs:usedMethod'] = $cal['calibration_method'];
        if (self::isNumeric($cal['standard_measurement_uncertainty'] ?? null)) {
            $calNode['d-si:standardUncertainty'] = ['@value' => (string)$cal['standard_measurement_uncertainty'], '@type' => 'xsd:decimal'];
        }
        if (self::isNumeric($cal['coverage_factor'] ?? null)) {
            $calNode['iot:coverageFactor'] = ['@value' => (string)$cal['coverage_factor'], '@type' => 'xsd:decimal'];
        }
        if (self::isNumeric($cal['expanded_measurement_uncertainty'] ?? null)) {
            $calNode['d-si:expandedUncertainty'] = ['@value' => (string)$cal['expanded_measurement_uncertainty'], '@type' => 'xsd:decimal'];
        }
        if (!empty($cal['distribution'])) $calNode['iot:distribution'] = $cal['distribution'];
        if (!empty($cal['calibration_status'])) $calNode['iot:calibrationStatus'] = $cal['calibration_status'];

        $graphNodes = [$calNode];

        $graphNodes[] = [
            '@id' => $sensorUri,
            '@type' => 'sosa:Sensor', // NOTE 3
            'dct:identifier' => $sensor['sensor_id'],
        ];

        if (!empty($cal['performance_location']) || self::isNumeric($cal['latitude'] ?? null) || self::isNumeric($cal['longitude'] ?? null)) {
            $locNode = ['@id' => "$calUri:location", '@type' => 'dccs:PerformanceLocation'];
            if (!empty($cal['performance_location'])) $locNode['rdfs:label'] = $cal['performance_location'];
            if (self::isNumeric($cal['latitude'] ?? null)) {
                $locNode['geo:lat'] = ['@value' => (string)$cal['latitude'], '@type' => 'xsd:decimal'];
            }
            if (self::isNumeric($cal['longitude'] ?? null)) {
                $locNode['geo:long'] = ['@value' => (string)$cal['longitude'], '@type' => 'xsd:decimal'];
            }
            $graphNodes[] = $locNode;
        }

        return [
            '@context' => [
                'dct'    => 'http://purl.org/dc/terms/',
                'ssn'    => 'http://www.w3.org/ns/ssn/',
                'sosa'   => 'http://www.w3.org/ns/sosa/',
                'iot'    => 'http://example.org/ns/iot#',
                'rdfs'   => 'http://www.w3.org/2000/01/rdf-schema#',
                'geo'    => 'http://www.w3.org/2003/01/geo/wgs84_pos#',
                'dccs'   => 'https://ptb.de/dccs/',
                'd-si'   => 'https://ptb.de/si/',
                'xsd'    => 'http://www.w3.org/2001/XMLSchema#',
            ],
            '@graph' => $graphNodes,
        ];
    }
}
?>