<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

require \dirname(__DIR__) . '/vendor/autoload.php';

$root = \dirname(__DIR__);
$document = Yaml::parseFile($root . '/openapi/openapi.yaml');
$config = Yaml::parseFile($root . '/openapi/generator.yaml');
$success = [];
foreach ($document['paths'] as $item) {
    foreach (['get', 'post', 'put', 'patch', 'delete'] as $verb) {
        if (!isset($item[$verb])) {
            continue;
        }
        $operation = $item[$verb];
        $id = $operation['operationId'];
        if (\in_array($id, ['sessions_list', 'sessions_destroy'], true)) {
            continue;
        }
        $tag = $operation['tags'][0];
        if ('MFA' === $tag) {
            $tag = 'login_otp_create' === $id ? 'Authorization' : 'Profile';
        }
        $resource = preg_replace('/[^a-zA-Z0-9]/', '', ucwords($tag)) . 'Resource.php';
        foreach ($operation['responses'] as $status => $response) {
            if ((int) $status >= 200 && (int) $status < 300) {
                $success[$resource][$config['operationIdNameMappings'][$id]][(int) $status] = empty($response['content']);
            }
        }
    }
}

// Append the new option after every existing argument, including contentType.
// This also rewrites forwarding calls, preserving positional and named calls from 4.0.
function appendOptionalArguments(string $source, string $options, string $methods): string
{
    $methods .= '(?:WithHttpInfo|AsyncWithHttpInfo|Async|Request|WithResponse)?';
    $pattern = '/(' . $methods . '\\()([^\\n()]*)(\\))/';
    return preg_replace_callback($pattern, static function (array $match) use ($options): string {
        $parameters = explode(', ', $match[2]);
        $optional = [];
        foreach ($parameters as $index => $parameter) {
            if (preg_match('/^\\$(?:' . $options . ')(?: = (?:false|null))?$/', $parameter)) {
                $optional[] = str_replace(' = false', ' = null', $parameter);
                unset($parameters[$index]);
            }
        }
        return $match[1] . implode(', ', [...$parameters, ...$optional]) . $match[3];
    }, $source) ?? throw new RuntimeException('Unable to preserve positional arguments');
}

// Keep existing positional calls compatible when the optional impersonation
// header is added to the generated methods. In particular, contentType stays
// in its original position.
function preserveImpersonationArguments(string $source): string
{
    return preg_replace_callback('/(\b\w+\()([^\n()]*)(\))/', static function (array $match): string {
        if (!str_contains($match[2], '$xImpersonateUser')) {
            return $match[0];
        }
        $parameters = explode(', ', $match[2]);
        foreach ($parameters as $index => $parameter) {
            if (preg_match('/^\$xImpersonateUser(?: = null)?$/', $parameter)) {
                unset($parameters[$index]);
                $parameters[] = $parameter;
                return $match[1] . implode(', ', $parameters) . $match[3];
            }
        }
        return $match[0];
    }, $source) ?? throw new RuntimeException('Unable to preserve impersonation arguments');
}

$locations = '(?:getCity|getCountry|getRegion|listAsns|listCities|listCountries|listIsps|listRegions)';
foreach (glob($root . '/src/Resource/*Resource.php') ?: [] as $path) {
    if ('SessionsResource.php' === basename($path)) {
        continue;
    }
    $source = (string) file_get_contents($path);
    if ('LocationsResource.php' === basename($path)) {
        $source = appendOptionalArguments($source, 'includeAsns|includeGeo', $locations);
        $source = str_replace(
            '            $includeAsns,' . "\n            'include_asns', // param base name",
            '            \\is_bool($includeAsns) ? ($includeAsns ? \'true\' : \'false\') : $includeAsns,' . "\n            'include_asns', // param base name",
            $source,
        );
        $source = str_replace(
            '            $includeGeo,' . "\n            'include_geo', // param base name",
            '            \\is_bool($includeGeo) ? ($includeGeo ? \'true\' : \'false\') : $includeGeo,' . "\n            'include_geo', // param base name",
            $source,
        );
        $docsPath = $root . '/docs/Api/LocationsResource.md';
        $docs = appendOptionalArguments((string) file_get_contents($docsPath), 'includeAsns|includeGeo', $locations);
        $docs = str_replace(', $includeAsns)', ', includeAsns: $includeAsns)', $docs);
        $docs = str_replace(', $includeGeo)', ', includeGeo: $includeGeo)', $docs);
        file_put_contents($docsPath, $docs);
    }
    // The existing location options must be ordered first so impersonation
    // remains the final argument on those methods as well.
    $source = preserveImpersonationArguments($source);
    $source = str_replace('$xImpersonateUser', '$impersonateUserId', $source);
    if ('LocationsResource.php' === basename($path)) {
        $source = appendOptionalArguments($source, 'maxCount|minCount', $locations);
        $docs = appendOptionalArguments((string) file_get_contents($docsPath), 'maxCount|minCount', $locations);
        $docs = str_replace(
            [', $maxCount', ', $minCount'],
            [', maxCount: $maxCount', ', minCount: $minCount'],
            $docs,
        );
        file_put_contents($docsPath, $docs);
    }
    if ('OrdersResource.php' === basename($path)) {
        // A separate quote DTO must not rename the existing PHP named argument.
        $source = str_replace('staticCheckoutQuoteRequest', 'staticCheckoutRequest', $source);
        $source = str_replace(
            '\ProxyRequest\Dto\StaticCheckoutQuoteRequest $staticCheckoutRequest',
            '\ProxyRequest\Dto\StaticCheckoutQuoteRequest|\ProxyRequest\Dto\StaticCheckoutRequest $staticCheckoutRequest',
            $source,
        );
        $source = appendOptionalArguments($source, 'endpointId', 'resetProxyPassword');
        $source = appendOptionalArguments($source, 'idempotencyKey', 'resetProxyPassword');
        $source = appendOptionalArguments($source, 'staticPasswordResetRequest', 'resetProxyPassword');
        $docsPath = $root . '/docs/Api/OrdersResource.md';
        $docs = appendOptionalArguments((string) file_get_contents($docsPath), 'endpointId', 'resetProxyPassword');
        $docs = appendOptionalArguments($docs, 'idempotencyKey', 'resetProxyPassword');
        $docs = appendOptionalArguments($docs, 'staticPasswordResetRequest', 'resetProxyPassword');
        $docs = str_replace('staticCheckoutQuoteRequest', 'staticCheckoutRequest', $docs);
        $docs = str_replace('$staticPasswordResetRequest = {};', '$staticPasswordResetRequest = null;', $docs);
        $docs = str_replace(
            'resetProxyPassword($id, $acceptLanguage, $xImpersonateUser, $endpointId, $idempotencyKey, $staticPasswordResetRequest)',
            'resetProxyPassword($id, $acceptLanguage, impersonateUserId: $xImpersonateUser, endpointId: $endpointId, idempotencyKey: $idempotencyKey, staticPasswordResetRequest: $staticPasswordResetRequest)',
            $docs,
        );
        file_put_contents($docsPath, $docs);
    }
    if ('AnalyticsResource.php' === basename($path)) {
        $source = str_replace(
            '            $includeSubUsers,' . "\n            'include_sub_users', // param base name",
            '            \\is_bool($includeSubUsers) ? ($includeSubUsers ? \'true\' : \'false\') : $includeSubUsers,' . "\n            'include_sub_users', // param base name",
            $source,
        );
        foreach (['start', 'end'] as $dateParameter) {
            $source = str_replace(
                '            $' . $dateParameter . ",\n            '" . $dateParameter . "', // param base name",
                '            \\ProxyRequest\\Support\\AnalyticsDate::serialize($' . $dateParameter . "),\n            '" . $dateParameter . "', // param base name",
                $source,
            );
            $source = str_replace('string|null $' . $dateParameter . ' ', '\\DateTimeInterface|string|int|float|null $' . $dateParameter . ' ', $source);
        }
    }
    $pattern = '/^    public function (\w+)WithHttpInfo\(([^\n]*)\)\n    \{\n(.*?)^    \}/ms';
    preg_match_all($pattern, $source, $methods, PREG_SET_ORDER);
    $typesByMethod = [];
    foreach ($methods as $match) {
        $method = $match[1];
        if (str_ends_with($method, 'Async')) {
            continue;
        }
        preg_match_all('/case (2\d\d):\s*return \$this->handleResponseWithDataType\(\s*\x27([^\x27]+)\x27/', $match[3], $types, PREG_SET_ORDER);
        $returnTypes = [];
        foreach ($types as $type) {
            $returnTypes[(int) $type[1]] = $type[2];
        }
        foreach ($success[basename($path)][$method] ?? [] as $status => $empty) {
            if ($empty) {
                $returnTypes[$status] = 'void';
            } elseif (!isset($returnTypes[$status])) {
                throw new RuntimeException("Unmapped success response: {$path}:{$method}:{$status}");
            }
        }
        if ([] === $returnTypes) {
            throw new RuntimeException("Missing response map for {$path}:{$method}");
        }
        $typesByMethod[$method] = $returnTypes;
    }
    $source = preg_replace_callback($pattern, static function (array $match) use ($typesByMethod): string {
        $method = $match[1];
        $async = str_ends_with($method, 'Async');
        $name = $async ? substr($method, 0, -5) : $method;
        if (!preg_match('/\$request = \$this->\w+Request\([^\n]*\);/', $match[3], $request)) {
            throw new RuntimeException("Missing request builder for {$method}");
        }
        $types = var_export($typesByMethod[$name], true);
        $send = $async ? 'sendAsync' : 'send';
        return "    public function {$method}WithHttpInfo({$match[2]})\n    {\n        {$request[0]}\n        return \\ProxyRequest\\Support\\ResponseHandler::{$send}(\$this->client, \$request, \$this->createHttpClientOption(), {$types});\n    }";
    }, $source);
    if (null === $source) {
        throw new RuntimeException('Unable to transform ' . $path);
    }
    file_put_contents($path, rtrim($source) . "\n");
}

// The upstream PHP generator flattens anyOf. Preserve the two concrete DTOs.
$invoice = (string) file_get_contents($root . '/src/Dto/Invoice.php');
$short = (string) file_get_contents($root . '/src/Dto/InvoiceShort.php');
preg_match_all('/public function (get\w+)\(\)/', $invoice, $fullGetters);
preg_match_all('/public function (get\w+)\(\)/', $short, $shortGetters);
$getters = array_intersect($fullGetters[1], $shortGetters[1]);
$interface = "<?php\n\nnamespace ProxyRequest\\Dto;\n\n/** Generated invoice read union; implemented by Invoice and InvoiceShort. */\ninterface InvoiceRead extends ModelInterface, \\ArrayAccess, \\JsonSerializable\n{\n";
foreach ($getters as $getter) {
    $interface .= "    public function {$getter}();\n";
}
file_put_contents($root . '/src/Dto/InvoiceRead.php', $interface . "}\n");

foreach (glob($root . '/src/Dto/*.php') ?: [] as $path) {
    $source = (string) file_get_contents($path);
    if (!str_contains($source, 'implements ModelInterface')) {
        file_put_contents($path, rtrim($source) . "\n");
        continue;
    }
    $source = preg_replace('/class (\w+) implements ModelInterface/', 'class $1 extends \\ProxyRequest\\Support\\AdditionalProperties implements ModelInterface', $source);
    if (\in_array(basename($path), ['Invoice.php', 'InvoiceShort.php'], true)) {
        $source = str_replace('implements ModelInterface,', 'implements ModelInterface, InvoiceRead,', $source);
    }
    file_put_contents($path, rtrim($source) . "\n");
}

$path = $root . '/src/ObjectSerializer.php';
$source = (string) file_get_contents($path);
$source = str_replace('if (is_callable($callable)) {', "if (is_callable(\$callable) && !(is_string(\$value) && str_ends_with(\$openAPIType, 'GatewayEnum'))) {", $source);
$source = str_replace('if (!in_array($data, $class::getAllowableEnumValues(), true)) {', "if (!in_array(\$data, \$class::getAllowableEnumValues(), true) && !(is_string(\$data) && str_ends_with(\$class, 'GatewayEnum'))) {", $source);
$source = str_replace('                $formats = $data::openAPIFormats();', '                $values = $data->getAdditionalProperties();' . "\n" . '                $formats = $data::openAPIFormats();', $source);
$source = str_replace("        if (method_exists(\$class, 'getAllowableEnumValues')) {", <<<'PHP'
            if ($class === '\ProxyRequest\Dto\InvoiceRead') {
                $data = is_string($data) ? json_decode($data, false, 512, JSON_THROW_ON_ERROR) : (object) $data;
                return self::deserialize($data, property_exists($data, 'package') ? '\ProxyRequest\Dto\Invoice' : '\ProxyRequest\Dto\InvoiceShort', $httpHeaders);
            }
            if (method_exists($class, 'getAllowableEnumValues')) {
    PHP, $source);
$source = preg_replace('/                if \(!isset\(\$data->\{\$instance::attributeMap\(\)\[\$property\]\}\)\) \{.*?                \}\n\n                if \(isset\(\$data->\{\$instance::attributeMap\(\)\[\$property\]\}\)\) \{/s', <<<'PHP'
                    if (!property_exists($data, $instance::attributeMap()[$property])) {
                        continue;
                    }

                    if (property_exists($data, $instance::attributeMap()[$property])) {
    PHP, $source);
$source = str_replace('            return $instance;', <<<'PHP'
                $instance->setAdditionalProperties(array_diff_key((array) $data, array_flip($instance::attributeMap())));
                return $instance;
    PHP, $source);
file_put_contents($path, $source);

// The template emits JSON literals in PHP examples for the checkout DTOs.
foreach (['OrdersResource', 'StaticProxiesResource'] as $resource) {
    $path = $root . '/docs/Api/' . $resource . '.md';
    $docs = preg_replace_callback(
        '~^\$staticCheckoutRequest = \{.*\}; // (\\\\ProxyRequest\\\\Dto\\\\StaticCheckout(?:Quote)?Request)$~m',
        static fn(array $match): string => '$staticCheckoutRequest = new ' . $match[1] . "(['gateway' => 'wallet']);",
        (string) file_get_contents($path),
    );
    file_put_contents($path, $docs);
}

$analyticsDocs = $root . '/docs/Api/AnalyticsResource.md';
$source = (string) file_get_contents($analyticsDocs);
foreach (['start', 'end'] as $dateParameter) {
    $source = str_replace('| **' . $dateParameter . '** | **string**|', '| **' . $dateParameter . '** | **DateTimeInterface / string / int / float**|', $source);
}
$source = preg_replace_callback('/\$(start|end) = ([^;\n]+); \/\/ string/', static fn(array $match): string => '$' . $match[1] . ' = ' . var_export($match[2], true) . '; // DateTimeInterface|string|int|float', $source);
file_put_contents($analyticsDocs, $source);
