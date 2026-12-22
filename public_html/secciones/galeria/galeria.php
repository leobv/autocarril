<?php
require_once __DIR__ . '/../../ml_config.php';
require_once __DIR__ . '/brand_icons.php';

// Obtener autos sincronizados de Mercado Libre
$autos = ml_get_autos();

// Si aún no se sincronizó con Mercado Libre, usamos los autos de respaldo
if (empty($autos)) {
    $autos = array(
        array(
            'id' => 'MLA-1447426873',
            'title' => 'Jeep Renegade 1.8 Sport At Plus 2019',
            'permalink' => 'https://auto.mercadolibre.com.ar/MLA-1447426873-jeep-renegade-18-sport-at-plus-2019-_JM',
            'brand' => 'Jeep',
            'year' => '2019',
            'km' => '65000',
            'fuel' => 'Nafta',
            'transmission' => 'Automática',
            'price' => 19500000,
            'currency' => 'ARS',
            'picture' => 'https://http2.mlstatic.com/D_NQ_NP_2X_876440-MLA78663416266_092024-F.webp'
        ),
        array(
            'id' => 'MLA-1453415673',
            'title' => 'Honda HR-V 1.8 Ex 2wd Cvt 2016',
            'permalink' => 'https://auto.mercadolibre.com.ar/MLA-1453415673-honda-hr-v-2016-18-ex-2wd-cvt-_JM',
            'brand' => 'Honda',
            'year' => '2016',
            'km' => '82000',
            'fuel' => 'Nafta',
            'transmission' => 'Automática',
            'price' => 18900000,
            'currency' => 'ARS',
            'picture' => 'https://http2.mlstatic.com/D_NQ_NP_2X_832136-MLA79479904982_102024-F.webp'
        )
    );
}

// Extraer marcas únicas presentes y conteo para los filtros
$marcas_conteo = array();
foreach ($autos as $a) {
    $b = !empty($a['brand']) ? trim($a['brand']) : 'Otros';
    if (!isset($marcas_conteo[$b])) {
        $marcas_conteo[$b] = 0;
    }
    $marcas_conteo[$b]++;
}
ksort($marcas_conteo);
$total_vehiculos = count($autos);
?>
<section id="portfolio" class="catalog-section">
    <div class="container">
        <div class="section-header text-center">
            <span class="section-badge"><i class="fa-solid fa-car"></i> Stock en Vivo</span>
            <h2 class="section-title text-center wow fadeInDown">Nuestros Autos Usados (<?php echo $total_vehiculos; ?>)</h2>
            <p class="section-subtitle text-center wow fadeInDown">
                Vehículos seleccionados, peritados y listos para transferir con la mejor financiación y garantía de confianza.
            </p>
        </div>

        <!-- Barra de búsqueda rápida en vivo -->
        <div class="catalog-search-wrapper text-center wow fadeInUp">
            <div class="search-input-group">
                <i class="fa-solid fa-magnifying-glass search-icon"></i>
                <input type="text" id="car-search-input" class="form-control car-search-field" placeholder="Buscá por marca, modelo o año (ej: 208, Cronos, Amarok, 2024)..." autocomplete="off">
                <button type="button" id="car-search-clear" class="search-clear-btn" style="display: none;"><i class="fa-solid fa-xmark"></i></button>
            </div>
        </div>

        <!-- Filtros dinámicos por Marca con conteos -->
        <div class="text-center catalog-filters-wrapper">
            <ul class="portfolio-filter">
                <li><a class="active" href="#" data-filter="*">Todos (<?php echo $total_vehiculos; ?>)</a></li>
                <?php foreach ($marcas_conteo as $marca_nombre => $cantidad): ?>
                    <?php 
                        $filter_class = '.' . preg_replace('/[^a-zA-Z0-9_-]/', '', $marca_nombre);
                    ?>
                    <li><a href="#" data-filter="<?php echo htmlspecialchars($filter_class); ?>"><?php echo ml_get_brand_icon_svg($marca_nombre); ?><span><?php echo htmlspecialchars($marca_nombre); ?> (<?php echo $cantidad; ?>)</span></a></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <!-- Listado de Autos -->
        <div class="portfolio-items row" id="cars-grid">
            <?php foreach ($autos as $auto): ?>
                <?php
                    $brand_clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $auto['brand']);
                    $img_url = !empty($auto['picture']) ? $auto['picture'] : 'images/local_fachada.jpg';
                    $title = htmlspecialchars($auto['title']);
                    $permalink = htmlspecialchars($auto['permalink']);
                    $year = !empty($auto['year']) ? htmlspecialchars($auto['year']) : '';
                    $km = !empty($auto['km']) ? number_format((float)str_replace(array('.', ','), '', $auto['km']), 0, ',', '.') . ' km' : '';
                    $fuel = !empty($auto['fuel']) ? htmlspecialchars($auto['fuel']) : '';
                    $trans = !empty($auto['transmission']) ? htmlspecialchars($auto['transmission']) : '';
                    $currency = isset($auto['currency']) ? $auto['currency'] : 'ARS';
                    $price_num = isset($auto['price']) ? (float)$auto['price'] : 0;
                    $price_str = ml_format_price($price_num, $currency);
                    
                    // Mensaje personalizado de WhatsApp con precio
                    $wa_text = "Hola Autocarril! Estoy interesado en el vehículo: " . $auto['title'];
                    if ($price_num > 0) {
                        $wa_text .= " (" . $price_str . ")";
                    }
                    $wa_text .= " - " . $auto['permalink'] . ". ¿Sigue disponible?";
                    $wa_url = "https://api.whatsapp.com/send?phone=" . WHATSAPP_PHONE . "&text=" . urlencode($wa_text);
                ?>
                <div class="portfolio-item col-xs-12 col-sm-6 col-md-4 <?php echo $brand_clean; ?>" data-title="<?php echo strtolower($title); ?>" data-brand="<?php echo strtolower($auto['brand']); ?>" data-year="<?php echo $year; ?>">
                    <div class="car-card">
                        <div class="car-img-wrapper">
                            <span class="car-badge-brand"><?php echo htmlspecialchars($auto['brand']); ?></span>
                            <img src="<?php echo htmlspecialchars($img_url); ?>" alt="<?php echo $title; ?>" loading="lazy">
                        </div>

                        <div class="car-content">
                            <?php $car_brand_icon = ml_get_brand_icon_svg($auto['brand'], 'car-title-brand-icon'); ?>
                            <div class="car-title-row">
                                <?php if ($car_brand_icon): ?>
                                    <span class="car-title-brand-badge" aria-hidden="true"><?php echo $car_brand_icon; ?></span>
                                <?php endif; ?>
                                <h3 class="car-title" title="<?php echo $title; ?>">
                                    <?php echo $title; ?>
                                </h3>
                            </div>

                            <div class="car-specs">
                                <?php if ($year): ?>
                                    <span class="car-spec-item" title="Año"><i class="fa-solid fa-calendar-days"></i> <?php echo $year; ?></span>
                                <?php endif; ?>
                                <?php if ($km): ?>
                                    <span class="car-spec-item" title="Kilometraje"><i class="fa-solid fa-gauge-high"></i> <?php echo $km; ?></span>
                                <?php endif; ?>
                                <?php if ($fuel): ?>
                                    <span class="car-spec-item" title="Combustible"><i class="fa-solid fa-gas-pump"></i> <?php echo $fuel; ?></span>
                                <?php endif; ?>
                                <?php if ($trans): ?>
                                    <span class="car-spec-item" title="Transmisión"><i class="fa-solid fa-gears"></i> <?php echo $trans; ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="car-price-box">
                                <span class="car-price <?php echo ($currency === 'USD') ? 'price-usd' : 'price-ars'; ?>">
                                    <?php echo $price_str; ?>
                                </span>
                            </div>

                            <div class="car-btn-group">
                                <a href="<?php echo $wa_url; ?>" target="_blank" class="btn-car-wa" title="Consultar por WhatsApp">
                                    <i class="fa-brands fa-whatsapp"></i> Consultar
                                </a>
                                <a href="<?php echo $permalink; ?>" target="_blank" class="btn-car-ml" title="Ver publicación en Mercado Libre">
                                    <i class="fa-solid fa-arrow-up-right-from-square"></i> Ver en ML
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div id="no-cars-match" class="alert alert-info text-center" style="display: none; margin-top: 30px; border-radius: 8px;">
            <i class="fa-solid fa-circle-info"></i> No encontramos vehículos que coincidan con tu búsqueda. <a href="#" id="reset-search-link" style="font-weight: bold; text-decoration: underline;">Ver todos los autos</a>
        </div>
    </div>
</section>
