<?php
/**
 * Configuración y funciones para la integración con la API de Mercado Libre
 * Autocarril Móviles
 */

// Credenciales de la Aplicación Mercado Libre
define('ML_APP_ID', '6439905593295557');
define('ML_CLIENT_SECRET', 'cFuynlObNm3HicqQ1vGCl0wy89zczpbS');
define('ML_REDIRECT_URI', 'https://autocarril.com.ar/ml_callback.php');

// Rutas de archivos de datos
define('ML_DATA_DIR', __DIR__ . '/data');
define('ML_TOKENS_FILE', ML_DATA_DIR . '/ml_tokens.json');
define('ML_AUTOS_FILE', ML_DATA_DIR . '/autos.json');

// ID de vendedor de Mercado Libre (Autocarril)
define('ML_USER_ID', '275211159');

// Teléfono para consultas directas de WhatsApp
define('WHATSAPP_PHONE', '541139359902');

// Crear directorio de datos si no existe
if (!is_dir(ML_DATA_DIR)) {
    @mkdir(ML_DATA_DIR, 0755, true);
}

define('ML_VERIFIER_FILE', ML_DATA_DIR . '/pkce_verifier.txt');
define('ML_STATUS_FILE', ML_DATA_DIR . '/ml_status.json');
define('ML_SYNC_LOCK_FILE', ML_DATA_DIR . '/ml_sync.lock');
define('ML_TOKEN_LOCK_FILE', ML_DATA_DIR . '/ml_token.lock');
define('ML_SYNC_INTERVAL', 10800); // 3 horas
define('ML_RETRY_COOLDOWN', 600);  // 10 minutos tras un error en auto-sync

/**
 * Escribir un archivo JSON de forma atómica
 */
function ml_write_json_atomic($path, $data) {
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $tmp = $path . '.tmp.' . getmypid();
    $written = @file_put_contents($tmp, $json, LOCK_EX);
    if ($written !== false) {
        if (@rename($tmp, $path)) {
            return $written;
        }
        @unlink($tmp);
    }
    return @file_put_contents($path, $json, LOCK_EX);
}

/**
 * Leer el último estado de sincronización guardado
 */
function ml_get_status() {
    if (!file_exists(ML_STATUS_FILE)) {
        return null;
    }
    $content = @file_get_contents(ML_STATUS_FILE);
    if ($content === false) {
        return null;
    }
    $data = json_decode($content, true);
    return is_array($data) ? $data : null;
}

/**
 * Guardar el estado de sincronización
 */
function ml_save_status($status_data) {
    return ml_write_json_atomic(ML_STATUS_FILE, $status_data);
}

/**
 * Formatear mensaje de error desde una respuesta de ml_http_request
 */
function ml_extract_api_error($res, $default_msg = 'Error desconocido') {
    $http_code = isset($res['code']) ? (int)$res['code'] : 0;
    $detail = '';

    if (!empty($res['error'])) {
        $detail = 'cURL: ' . $res['error'];
    } elseif (isset($res['data']) && is_array($res['data'])) {
        $parts = array();
        if (!empty($res['data']['message'])) {
            $parts[] = $res['data']['message'];
        }
        if (!empty($res['data']['error_description']) && $res['data']['error_description'] !== (isset($res['data']['message']) ? $res['data']['message'] : '')) {
            $parts[] = $res['data']['error_description'];
        }
        if (!empty($res['data']['error'])) {
            $err_val = is_array($res['data']['error']) ? json_encode($res['data']['error']) : $res['data']['error'];
            if (!in_array($err_val, $parts)) {
                $parts[] = $err_val;
            }
        }
        if (!empty($res['data']['cause']) && is_array($res['data']['cause'])) {
            $cause_parts = array();
            foreach ($res['data']['cause'] as $c) {
                if (is_array($c) && !empty($c['message'])) {
                    $cause_parts[] = $c['message'];
                } elseif (is_string($c)) {
                    $cause_parts[] = $c;
                }
            }
            if (!empty($cause_parts)) {
                $parts[] = implode('; ', $cause_parts);
            }
        }
        if (!empty($parts)) {
            $detail = implode(' - ', $parts);
        }
    } elseif (!empty($res['raw']) && is_string($res['raw'])) {
        $snippet = trim(substr(strip_tags($res['raw']), 0, 200));
        if (!empty($snippet)) {
            $detail = $snippet;
        }
    }

    if (empty($detail)) {
        $detail = $default_msg;
    }

    if ($http_code > 0) {
        return 'HTTP ' . $http_code . ': ' . $detail;
    }
    return $detail;
}

/**
 * Generar y almacenar el code_verifier y code_challenge para PKCE
 */
function ml_generate_pkce() {
    // Generar verifier aleatorio de 64 caracteres
    $verifier = bin2hex(openssl_random_pseudo_bytes(32));
    // Calcular challenge SHA-256 en formato Base64URL
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    
    // Guardar verifier en archivo seguro y cookie
    file_put_contents(ML_VERIFIER_FILE, $verifier);
    if (!headers_sent()) {
        @setcookie('ml_verifier', $verifier, time() + 3600, '/', '', true, true);
    }
    
    return array('verifier' => $verifier, 'challenge' => $challenge);
}

/**
 * Obtener el code_verifier guardado
 */
function ml_get_pkce_verifier() {
    if (file_exists(ML_VERIFIER_FILE)) {
        $val = trim(file_get_contents(ML_VERIFIER_FILE));
        if (!empty($val)) return $val;
    }
    if (isset($_COOKIE['ml_verifier']) && !empty($_COOKIE['ml_verifier'])) {
        return trim($_COOKIE['ml_verifier']);
    }
    return null;
}

/**
 * Obtener la URL de autorización para conectar la cuenta con PKCE
 */
function ml_get_auth_url() {
    $pkce = ml_generate_pkce();
    
    $params = array(
        'response_type'         => 'code',
        'client_id'             => ML_APP_ID,
        'redirect_uri'          => ML_REDIRECT_URI,
        'code_challenge'        => $pkce['challenge'],
        'code_challenge_method' => 'S256'
    );
    return 'https://auth.mercadolibre.com.ar/authorization?' . http_build_query($params);
}

/**
 * Realizar petición HTTP con cURL
 */
function ml_http_request($url, $token = null, $method = 'GET', $data = null) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    
    $headers = array(
        'Accept: application/json',
        'User-Agent: AutocarrilWeb/1.0'
    );
    
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($data) {
            if (is_array($data)) {
                $headers[] = 'Content-Type: application/x-www-form-urlencoded';
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
            } else {
                $headers[] = 'Content-Type: application/json';
                curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
            }
        }
    }
    
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        return array('success' => false, 'code' => $http_code, 'error' => $error, 'data' => null);
    }
    
    $json = json_decode($response, true);
    return array('success' => ($http_code >= 200 && $http_code < 300), 'code' => $http_code, 'data' => $json, 'raw' => $response);
}

/**
 * Leer los tokens guardados
 */
function ml_get_tokens() {
    if (!file_exists(ML_TOKENS_FILE)) {
        return null;
    }
    $content = file_get_contents(ML_TOKENS_FILE);
    return json_decode($content, true);
}

/**
 * Guardar los tokens de forma atómica
 */
function ml_save_tokens($tokens_data) {
    if (!isset($tokens_data['created_at'])) {
        $tokens_data['created_at'] = time();
    }
    return ml_write_json_atomic(ML_TOKENS_FILE, $tokens_data);
}

/**
 * Obtener el estado actual del token guardado (sin exponer secretos)
 */
function ml_get_token_status() {
    $tokens = ml_get_tokens();
    if (!$tokens || empty($tokens['access_token'])) {
        return array(
            'connected'         => false,
            'has_refresh_token' => false,
            'is_expired'        => true,
            'created_at'        => 0,
            'expires_at'        => 0,
            'seconds_left'      => 0,
            'user_id'           => null,
            'nickname'          => '',
            'scope'             => ''
        );
    }

    $expires_in = isset($tokens['expires_in']) ? (int)$tokens['expires_in'] : 21600;
    $created_at = isset($tokens['created_at']) ? (int)$tokens['created_at'] : 0;
    $expires_at = $created_at > 0 ? ($created_at + $expires_in) : 0;
    $seconds_left = $expires_at > 0 ? ($expires_at - time()) : 0;
    $is_expired = ($created_at <= 0) || ($seconds_left <= 300);

    return array(
        'connected'         => true,
        'has_refresh_token' => !empty($tokens['refresh_token']),
        'is_expired'        => $is_expired,
        'created_at'        => $created_at,
        'expires_at'        => $expires_at,
        'seconds_left'      => $seconds_left > 0 ? $seconds_left : 0,
        'user_id'           => isset($tokens['user_id']) ? (string)$tokens['user_id'] : null,
        'nickname'          => isset($tokens['nickname']) ? (string)$tokens['nickname'] : '',
        'scope'             => isset($tokens['scope']) ? (string)$tokens['scope'] : ''
    );
}

/**
 * Canjear código de autorización por Access Token con soporte PKCE
 */
function ml_exchange_code($code) {
    $url = 'https://api.mercadolibre.com/oauth/token';
    $verifier = ml_get_pkce_verifier();
    
    $post_data = array(
        'grant_type'    => 'authorization_code',
        'client_id'     => ML_APP_ID,
        'client_secret' => ML_CLIENT_SECRET,
        'code'          => $code,
        'redirect_uri'  => ML_REDIRECT_URI
    );
    
    if (!empty($verifier)) {
        $post_data['code_verifier'] = $verifier;
    }
    
    $res = ml_http_request($url, null, 'POST', $post_data);
    if ($res['success'] && isset($res['data']['access_token'])) {
        $data = $res['data'];
        $data['created_at'] = time();
        ml_save_tokens($data);
        @unlink(ML_VERIFIER_FILE);

        // Limpiar estado previo de re-autenticación si existía
        $prev_status = ml_get_status();
        ml_save_status(array(
            'last_attempt' => time(),
            'last_success' => isset($prev_status['last_success']) ? (int)$prev_status['last_success'] : 0,
            'last_total'   => isset($prev_status['last_total']) ? (int)$prev_status['last_total'] : 0,
            'success'      => true,
            'code'         => 200,
            'needs_reauth' => false,
            'error'        => null
        ));

        return array('success' => true, 'tokens' => $data);
    }
    
    return array(
        'success' => false,
        'code'    => isset($res['code']) ? (int)$res['code'] : 0,
        'error'   => ml_extract_api_error($res, 'Error al obtener token')
    );
}

/**
 * Renovar el Access Token usando refresh_token
 */
function ml_refresh_access_token($tokens) {
    if (empty($tokens['refresh_token'])) {
        return array(
            'success'      => false,
            'access_token' => null,
            'needs_reauth' => true,
            'code'         => 0,
            'error'        => 'No hay refresh_token guardado. Verificá que la app de Mercado Libre tenga habilitado offline_access y volvé a vincular la cuenta.'
        );
    }

    $url = 'https://api.mercadolibre.com/oauth/token';
    $post_data = array(
        'grant_type'    => 'refresh_token',
        'client_id'     => ML_APP_ID,
        'client_secret' => ML_CLIENT_SECRET,
        'refresh_token' => $tokens['refresh_token']
    );

    $res = ml_http_request($url, null, 'POST', $post_data);
    if ($res['success'] && !empty($res['data']['access_token'])) {
        $new_data = $res['data'];
        $new_data['created_at'] = time();
        // Preservar datos de usuario y refresh_token si no vinieron en la respuesta
        if (isset($tokens['user_id']) && !isset($new_data['user_id'])) {
            $new_data['user_id'] = $tokens['user_id'];
        }
        if (isset($tokens['nickname']) && !isset($new_data['nickname'])) {
            $new_data['nickname'] = $tokens['nickname'];
        }
        if (!isset($new_data['refresh_token']) && !empty($tokens['refresh_token'])) {
            $new_data['refresh_token'] = $tokens['refresh_token'];
        }
        ml_save_tokens($new_data);
        return array(
            'success'      => true,
            'access_token' => $new_data['access_token'],
            'tokens'       => $new_data
        );
    }

    $err = ml_extract_api_error($res, 'Error al renovar el token');
    $err_code = isset($res['data']['error']) ? $res['data']['error'] : '';
    $http_code = isset($res['code']) ? (int)$res['code'] : 0;
    $needs_reauth = ($http_code == 400 || $http_code == 401 || $err_code === 'invalid_grant' || $err_code === 'invalid_token');

    return array(
        'success'      => false,
        'access_token' => null,
        'needs_reauth' => $needs_reauth,
        'code'         => $http_code,
        'error'        => $err
    );
}

/**
 * Asegurar un Access Token válido con lock exclusivo para evitar carreras al rotar refresh_token
 */
function ml_ensure_valid_access_token($force_refresh = false, $failed_token = null) {
    $fp = @fopen(ML_TOKEN_LOCK_FILE, 'c');
    if ($fp) {
        @flock($fp, LOCK_EX);
    }

    $tokens = ml_get_tokens();
    if (!$tokens || empty($tokens['access_token'])) {
        if ($fp) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
        return array(
            'success'      => false,
            'access_token' => null,
            'needs_reauth' => true,
            'code'         => 0,
            'error'        => 'No hay cuenta de Mercado Libre vinculada.'
        );
    }

    $expires_in = isset($tokens['expires_in']) ? (int)$tokens['expires_in'] : 21600;
    $created_at = isset($tokens['created_at']) ? (int)$tokens['created_at'] : 0;
    $is_expired = ($created_at <= 0) || ((time() - $created_at) > ($expires_in - 300));

    // Si otro proceso ya renovó el token mientras esperábamos el lock, reutilizarlo
    if ($force_refresh && $failed_token !== null && $tokens['access_token'] !== $failed_token && !$is_expired) {
        if ($fp) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
        return array(
            'success'      => true,
            'access_token' => $tokens['access_token'],
            'tokens'       => $tokens
        );
    }

    if ($is_expired || $force_refresh) {
        $ref = ml_refresh_access_token($tokens);
        if ($fp) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
        return $ref;
    }

    if ($fp) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
    return array(
        'success'      => true,
        'access_token' => $tokens['access_token'],
        'tokens'       => $tokens
    );
}

/**
 * Obtener un Access Token válido (compatibilidad con llamadas existentes)
 */
function ml_get_valid_access_token() {
    $res = ml_ensure_valid_access_token(false);
    return $res['success'] ? $res['access_token'] : null;
}

/**
 * Sincronizar publicaciones de vehículos desde Mercado Libre
 * Nunca sobrescribe autos.json con vacío si ocurre un error de API o autenticación.
 */
function ml_sync_items($non_blocking = false) {
    $fp = @fopen(ML_SYNC_LOCK_FILE, 'c');
    if ($fp) {
        $lock_flags = $non_blocking ? (LOCK_EX | LOCK_NB) : LOCK_EX;
        if (!@flock($fp, $lock_flags)) {
            @fclose($fp);
            return array(
                'success' => false,
                'busy'    => true,
                'message' => 'Sincronización en curso en otro proceso.'
            );
        }
    }

    $prev_status = ml_get_status();
    $last_success = ($prev_status && isset($prev_status['last_success'])) ? (int)$prev_status['last_success'] : 0;
    $last_total = ($prev_status && isset($prev_status['last_total'])) ? (int)$prev_status['last_total'] : 0;

    $fail_and_unlock = function($message, $code = 0, $needs_reauth = false) use ($fp, $last_success, $last_total) {
        ml_save_status(array(
            'last_attempt' => time(),
            'last_success' => $last_success,
            'last_total'   => $last_total,
            'success'      => false,
            'code'         => (int)$code,
            'needs_reauth' => (bool)$needs_reauth,
            'error'        => $message
        ));
        if ($fp) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
        return array(
            'success'      => false,
            'code'         => (int)$code,
            'needs_reauth' => (bool)$needs_reauth,
            'message'      => $message
        );
    };

    $token_res = ml_ensure_valid_access_token(false);
    if (!$token_res['success'] || empty($token_res['access_token'])) {
        return $fail_and_unlock(
            isset($token_res['error']) ? $token_res['error'] : 'No se pudo obtener un token válido de Mercado Libre.',
            isset($token_res['code']) ? (int)$token_res['code'] : 0,
            !empty($token_res['needs_reauth'])
        );
    }

    $access_token = $token_res['access_token'];
    $tokens = isset($token_res['tokens']) ? $token_res['tokens'] : ml_get_tokens();
    $user_id = isset($tokens['user_id']) ? $tokens['user_id'] : null;
    $did_retry_auth = false;

    // Si no tenemos el user_id, lo consultamos a /users/me
    if (!$user_id) {
        $me_res = ml_http_request('https://api.mercadolibre.com/users/me', $access_token);
        if (isset($me_res['code']) && (int)$me_res['code'] == 401 && !$did_retry_auth) {
            $retry_tok = ml_ensure_valid_access_token(true, $access_token);
            if ($retry_tok['success'] && !empty($retry_tok['access_token'])) {
                $access_token = $retry_tok['access_token'];
                $tokens = isset($retry_tok['tokens']) ? $retry_tok['tokens'] : ml_get_tokens();
                $did_retry_auth = true;
                $me_res = ml_http_request('https://api.mercadolibre.com/users/me', $access_token);
            } else {
                return $fail_and_unlock(
                    isset($retry_tok['error']) ? $retry_tok['error'] : 'Token rechazado al consultar /users/me.',
                    isset($retry_tok['code']) ? (int)$retry_tok['code'] : 401,
                    true
                );
            }
        }

        if ($me_res['success'] && isset($me_res['data']['id'])) {
            $user_id = $me_res['data']['id'];
            $tokens['user_id'] = $user_id;
            $tokens['nickname'] = isset($me_res['data']['nickname']) ? $me_res['data']['nickname'] : '';
            ml_save_tokens($tokens);
        } else {
            $me_code = isset($me_res['code']) ? (int)$me_res['code'] : 0;
            return $fail_and_unlock(
                'No se pudo obtener el ID de usuario de Mercado Libre (' . ml_extract_api_error($me_res, 'Error en /users/me') . ').',
                $me_code,
                ($me_code == 401 || $me_code == 403)
            );
        }
    }

    // Consultar todos los ítems activos del vendedor
    $offset = 0;
    $limit = 50;
    $all_item_ids = array();

    do {
        $search_url = "https://api.mercadolibre.com/users/{$user_id}/items/search?status=active&limit={$limit}&offset={$offset}";
        $search_res = ml_http_request($search_url, $access_token);

        if (isset($search_res['code']) && (int)$search_res['code'] == 401 && !$did_retry_auth) {
            $retry_tok = ml_ensure_valid_access_token(true, $access_token);
            if ($retry_tok['success'] && !empty($retry_tok['access_token'])) {
                $access_token = $retry_tok['access_token'];
                $did_retry_auth = true;
                $search_res = ml_http_request($search_url, $access_token);
            } else {
                return $fail_and_unlock(
                    isset($retry_tok['error']) ? $retry_tok['error'] : 'No se pudo renovar la sesión con Mercado Libre.',
                    isset($retry_tok['code']) ? (int)$retry_tok['code'] : 401,
                    true
                );
            }
        }

        if (!$search_res['success'] || !isset($search_res['data']['results']) || !is_array($search_res['data']['results'])) {
            $s_code = isset($search_res['code']) ? (int)$search_res['code'] : 0;
            return $fail_and_unlock(
                'Error al listar publicaciones activas: ' . ml_extract_api_error($search_res, 'Respuesta inválida de Mercado Libre'),
                $s_code,
                ($s_code == 401 || $s_code == 403)
            );
        }

        $results = $search_res['data']['results'];
        if (empty($results)) {
            break;
        }

        $all_item_ids = array_merge($all_item_ids, $results);
        $total = isset($search_res['data']['paging']['total']) ? (int)$search_res['data']['paging']['total'] : count($all_item_ids);
        $offset += $limit;
    } while ($offset < $total && $offset < 200); // Límite de seguridad

    // Solo si la consulta respondió 200 OK y realmente no hay publicaciones activas
    if (empty($all_item_ids)) {
        $now = time();
        $payload = array(
            'last_sync' => $now,
            'total'     => 0,
            'autos'     => array()
        );
        ml_write_json_atomic(ML_AUTOS_FILE, $payload);
        ml_save_status(array(
            'last_attempt' => $now,
            'last_success' => $now,
            'last_total'   => 0,
            'success'      => true,
            'code'         => 200,
            'needs_reauth' => false,
            'error'        => null
        ));
        if ($fp) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
        return array('success' => true, 'total' => 0, 'autos' => array());
    }

    // Consultar detalles de los ítems en bloques de 20 (máximo por llamada multi-get)
    $autos = array();
    $chunk_errors = array();
    $last_chunk_code = 0;
    $chunks = array_chunk($all_item_ids, 20);

    foreach ($chunks as $chunk) {
        $ids_str = implode(',', $chunk);
        $items_url = "https://api.mercadolibre.com/items?ids={$ids_str}&attributes=id,title,price,currency_id,permalink,thumbnail,pictures,attributes,status";
        $items_res = ml_http_request($items_url, $access_token);

        if (!$items_res['success'] || !is_array($items_res['data'])) {
            $last_chunk_code = isset($items_res['code']) ? (int)$items_res['code'] : 0;
            $chunk_errors[] = ml_extract_api_error($items_res, 'Error en /items');
            continue;
        }

        foreach ($items_res['data'] as $item_wrapper) {
            if (isset($item_wrapper['code']) && $item_wrapper['code'] == 200 && isset($item_wrapper['body'])) {
                $item = $item_wrapper['body'];

                // Extraer atributos del auto
                $brand = '';
                $model = '';
                $year = '';
                $km = '';
                $fuel = '';
                $transmission = '';
                $doors = '';
                $color = '';

                if (isset($item['attributes']) && is_array($item['attributes'])) {
                    foreach ($item['attributes'] as $attr) {
                        $aid = isset($attr['id']) ? strtoupper($attr['id']) : '';
                        $val = isset($attr['value_name']) ? $attr['value_name'] : '';

                        switch ($aid) {
                            case 'BRAND':
                                $brand = $val;
                                break;
                            case 'MODEL':
                                $model = $val;
                                break;
                            case 'VEHICLE_YEAR':
                                $year = $val;
                                break;
                            case 'KILOMETERS':
                                $km = $val;
                                break;
                            case 'FUEL_TYPE':
                                $fuel = $val;
                                break;
                            case 'TRANSMISSION':
                                $transmission = $val;
                                break;
                            case 'DOORS':
                                $doors = $val;
                                break;
                            case 'COLOR':
                                $color = $val;
                                break;
                        }
                    }
                }

                // Si no vino la marca, intentar inferirla del título
                if (empty($brand) && !empty($item['title'])) {
                    $parts = explode(' ', trim($item['title']));
                    $brand = $parts[0];
                }

                // Imagen en alta definición
                $picture_url = '';
                if (!empty($item['pictures']) && is_array($item['pictures'])) {
                    $first_pic = $item['pictures'][0];
                    $picture_url = !empty($first_pic['secure_url']) ? $first_pic['secure_url'] : (isset($first_pic['url']) ? $first_pic['url'] : '');
                }
                if (empty($picture_url) && !empty($item['thumbnail'])) {
                    // Intentar mejorar calidad de thumbnail
                    $picture_url = str_replace('-I.jpg', '-O.jpg', $item['thumbnail']);
                }

                // Formatear precio
                $price = isset($item['price']) ? (float)$item['price'] : 0;
                $currency = isset($item['currency_id']) ? $item['currency_id'] : 'ARS';

                $autos[] = array(
                    'id'           => $item['id'],
                    'title'        => $item['title'],
                    'permalink'    => $item['permalink'],
                    'brand'        => ucfirst(trim($brand)),
                    'model'        => $model,
                    'year'         => $year,
                    'km'           => $km,
                    'fuel'         => $fuel,
                    'transmission' => $transmission,
                    'doors'        => $doors,
                    'color'        => $color,
                    'price'        => $price,
                    'currency'     => $currency,
                    'picture'      => $picture_url,
                    'status'       => isset($item['status']) ? $item['status'] : 'active'
                );
            } else {
                $w_code = isset($item_wrapper['code']) ? (int)$item_wrapper['code'] : 0;
                if ($w_code > 0) {
                    $last_chunk_code = $w_code;
                }
                $w_msg = isset($item_wrapper['body']['message']) ? $item_wrapper['body']['message'] : 'No disponible';
                $w_id = isset($item_wrapper['body']['id']) ? $item_wrapper['body']['id'] : '';
                if (count($chunk_errors) < 5) {
                    $chunk_errors[] = 'HTTP ' . $w_code . ($w_id ? ' (' . $w_id . ')' : '') . ': ' . $w_msg;
                }
            }
        }
    }

    // Si había IDs pero no se pudo cargar ningún detalle, NO sobrescribir autos.json
    if (empty($autos)) {
        $err_detail = !empty($chunk_errors) ? implode(' | ', array_slice($chunk_errors, 0, 3)) : 'Sin detalles válidos';
        return $fail_and_unlock(
            'Se encontraron ' . count($all_item_ids) . ' publicaciones pero no se pudieron cargar sus detalles: ' . $err_detail,
            $last_chunk_code,
            false
        );
    }

    $now = time();
    $payload = array(
        'last_sync' => $now,
        'total'     => count($autos),
        'autos'     => $autos
    );
    ml_write_json_atomic(ML_AUTOS_FILE, $payload);

    $warning = !empty($chunk_errors) ? implode(' | ', array_slice($chunk_errors, 0, 3)) : null;
    ml_save_status(array(
        'last_attempt' => $now,
        'last_success' => $now,
        'last_total'   => count($autos),
        'success'      => true,
        'code'         => 200,
        'needs_reauth' => false,
        'error'        => null,
        'warning'      => $warning
    ));

    if ($fp) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }

    $result = array('success' => true, 'total' => count($autos), 'autos' => $autos);
    if ($warning !== null) {
        $result['warning'] = $warning;
    }
    return $result;
}

/**
 * Obtener la lista de autos guardados (preserva caché ante fallos temporales)
 */
function ml_get_autos() {
    $cached_autos = array();
    $last_sync = 0;
    $has_cache_file = file_exists(ML_AUTOS_FILE);

    if ($has_cache_file) {
        $content = @file_get_contents(ML_AUTOS_FILE);
        $data = ($content !== false) ? json_decode($content, true) : null;
        if (is_array($data) && isset($data['autos']) && is_array($data['autos'])) {
            $cached_autos = $data['autos'];
            $last_sync = isset($data['last_sync']) ? (int)$data['last_sync'] : 0;
        }
    }

    $needs_sync = (!$has_cache_file || empty($cached_autos) || (time() - $last_sync > ML_SYNC_INTERVAL));
    if ($needs_sync && file_exists(ML_TOKENS_FILE)) {
        // Backoff: evitar golpear la API en cada visita si el último intento falló recientemente
        $status = ml_get_status();
        $in_cooldown = (
            $status &&
            isset($status['success']) &&
            $status['success'] === false &&
            isset($status['last_attempt']) &&
            (time() - (int)$status['last_attempt'] < ML_RETRY_COOLDOWN)
        );

        if (!$in_cooldown) {
            $res = ml_sync_items(true);
            if ($res['success'] && !empty($res['autos'])) {
                return $res['autos'];
            }
        }
    }

    return $cached_autos;
}

/**
 * Formatear precio con signo y separador de miles
 */
function ml_format_price($price, $currency = 'ARS') {
    if ($price <= 0) return 'Consultar precio';
    $symbol = ($currency === 'USD') ? 'U$S ' : '$ ';
    return $symbol . number_format($price, 0, ',', '.');
}
