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
 * Guardar los tokens
 */
function ml_save_tokens($tokens_data) {
    if (!isset($tokens_data['created_at'])) {
        $tokens_data['created_at'] = time();
    }
    return file_put_contents(ML_TOKENS_FILE, json_encode($tokens_data, JSON_PRETTY_PRINT));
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
        return array('success' => true, 'tokens' => $data);
    }
    
    $err_msg = 'Error al obtener token';
    if (isset($res['data']['message'])) {
        $err_msg = $res['data']['message'];
    } elseif (isset($res['data']['error_description'])) {
        $err_msg = $res['data']['error_description'];
    } elseif (isset($res['data']['error'])) {
        $err_msg = $res['data']['error'];
    }
    return array('success' => false, 'error' => $err_msg);
}

/**
 * Obtener un Access Token válido (lo renueva automáticamente si venció)
 */
function ml_get_valid_access_token() {
    $tokens = ml_get_tokens();
    if (!$tokens || !isset($tokens['access_token'])) {
        return null;
    }
    
    // Verificar expiración (dejamos un margen de 5 minutos = 300 seg)
    $expires_in = isset($tokens['expires_in']) ? (int)$tokens['expires_in'] : 21600;
    $created_at = isset($tokens['created_at']) ? (int)$tokens['created_at'] : 0;
    
    if ((time() - $created_at) > ($expires_in - 300)) {
        // Token expirado o próximo a expirar, renovar con refresh_token
        if (isset($tokens['refresh_token'])) {
            $url = 'https://api.mercadolibre.com/oauth/token';
            $post_data = array(
                'grant_type'    => 'refresh_token',
                'client_id'     => ML_APP_ID,
                'client_secret' => ML_CLIENT_SECRET,
                'refresh_token' => $tokens['refresh_token']
            );
            $res = ml_http_request($url, null, 'POST', $post_data);
            if ($res['success'] && isset($res['data']['access_token'])) {
                $new_data = $res['data'];
                $new_data['created_at'] = time();
                // Preservar datos de usuario si existían
                if (isset($tokens['user_id']) && !isset($new_data['user_id'])) {
                    $new_data['user_id'] = $tokens['user_id'];
                }
                ml_save_tokens($new_data);
                return $new_data['access_token'];
            }
        }
    }
    
    return $tokens['access_token'];
}

/**
 * Sincronizar publicaciones de vehículos desde Mercado Libre
 */
function ml_sync_items() {
    $access_token = ml_get_valid_access_token();
    if (!$access_token) {
        return array('success' => false, 'message' => 'No hay cuenta de Mercado Libre vinculada.');
    }
    
    $tokens = ml_get_tokens();
    $user_id = isset($tokens['user_id']) ? $tokens['user_id'] : null;
    
    // Si no tenemos el user_id, lo consultamos a /users/me
    if (!$user_id) {
        $me_res = ml_http_request('https://api.mercadolibre.com/users/me', $access_token);
        if ($me_res['success'] && isset($me_res['data']['id'])) {
            $user_id = $me_res['data']['id'];
            $tokens['user_id'] = $user_id;
            $tokens['nickname'] = isset($me_res['data']['nickname']) ? $me_res['data']['nickname'] : '';
            ml_save_tokens($tokens);
        } else {
            return array('success' => false, 'message' => 'No se pudo obtener el ID de usuario de Mercado Libre.');
        }
    }
    
    // Consultar todos los ítems activos del vendedor
    $offset = 0;
    $limit = 50;
    $all_item_ids = array();
    
    do {
        $search_url = "https://api.mercadolibre.com/users/{$user_id}/items/search?status=active&limit={$limit}&offset={$offset}";
        $search_res = ml_http_request($search_url, $access_token);
        
        if (!$search_res['success'] || !isset($search_res['data']['results'])) {
            break;
        }
        
        $results = $search_res['data']['results'];
        if (empty($results)) {
            break;
        }
        
        $all_item_ids = array_merge($all_item_ids, $results);
        $total = isset($search_res['data']['paging']['total']) ? (int)$search_res['data']['paging']['total'] : count($all_item_ids);
        $offset += $limit;
    } while ($offset < $total && $offset < 200); // Límite de seguridad
    
    if (empty($all_item_ids)) {
        // Guardar lista vacía
        $payload = array(
            'last_sync' => time(),
            'total' => 0,
            'autos' => array()
        );
        file_put_contents(ML_AUTOS_FILE, json_encode($payload, JSON_PRETTY_PRINT));
        return array('success' => true, 'total' => 0, 'autos' => array());
    }
    
    // Consultar detalles de los ítems en bloques de 20 (máximo por llamada multi-get)
    $autos = array();
    $chunks = array_chunk($all_item_ids, 20);
    
    foreach ($chunks as $chunk) {
        $ids_str = implode(',', $chunk);
        $items_url = "https://api.mercadolibre.com/items?ids={$ids_str}&attributes=id,title,price,currency_id,permalink,thumbnail,pictures,attributes,status";
        $items_res = ml_http_request($items_url, $access_token);
        
        if ($items_res['success'] && is_array($items_res['data'])) {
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
                }
            }
        }
    }
    
    $payload = array(
        'last_sync' => time(),
        'total'     => count($autos),
        'autos'     => $autos
    );
    
    file_put_contents(ML_AUTOS_FILE, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    return array('success' => true, 'total' => count($autos), 'autos' => $autos);
}

/**
 * Obtener la lista de autos guardados
 */
function ml_get_autos() {
    if (!file_exists(ML_AUTOS_FILE)) {
        if (file_exists(ML_TOKENS_FILE)) {
            $res = ml_sync_items();
            if ($res['success'] && !empty($res['autos'])) {
                return $res['autos'];
            }
        }
        return array();
    }
    $content = file_get_contents(ML_AUTOS_FILE);
    $data = json_decode($content, true);
    if ($data && isset($data['autos'])) {
        // Auto-refresco inteligente: si pasaron más de 3 horas (10800 segundos), se actualiza automáticamente con Mercado Libre
        if (isset($data['last_sync']) && (time() - (int)$data['last_sync'] > 10800)) {
            $res = ml_sync_items();
            if ($res['success'] && !empty($res['autos'])) {
                return $res['autos'];
            }
        }
        return $data['autos'];
    }
    return array();
}

/**
 * Formatear precio con signo y separador de miles
 */
function ml_format_price($price, $currency = 'ARS') {
    if ($price <= 0) return 'Consultar precio';
    $symbol = ($currency === 'USD') ? 'U$S ' : '$ ';
    return $symbol . number_format($price, 0, ',', '.');
}
