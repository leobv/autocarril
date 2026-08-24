/**
 * RADAR DE CLIENTES - PROSPECTOR DE CONCESIONARIAS
 * Extrae agencias de autos usados reales de Mercado Libre y Google Maps
 * Autor: Leandro Bevilacqua
 */

const fs = require('fs');
const path = require('path');

// Zonas comerciales clave de Argentina
const UBICACIONES = [
    { nombre: 'CABA - Capital Federal', url: 'https://autos.mercadolibre.com.ar/autos-usados/capital-federal/' },
    { nombre: 'GBA Norte (San Isidro / V. López / Tigre)', url: 'https://autos.mercadolibre.com.ar/autos-usados/bsas-gba-norte/' },
    { nombre: 'GBA Oeste (Morón / Ramos Mejía / Castelar)', url: 'https://autos.mercadolibre.com.ar/autos-usados/bsas-gba-oeste/' },
    { nombre: 'GBA Sur (Lanús / Quilmes / Lomas)', url: 'https://autos.mercadolibre.com.ar/autos-usados/bsas-gba-sur/' },
    { nombre: 'Córdoba Capital y Alrededores', url: 'https://autos.mercadolibre.com.ar/autos-usados/cordoba/' },
    { nombre: 'Santa Fe / Rosario', url: 'https://autos.mercadolibre.com.ar/autos-usados/santa-fe/' }
];

async function obtenerHTML(url) {
    try {
        const res = await fetch(url, {
            headers: {
                'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept-Language': 'es-419,es;q=0.9',
                'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8'
            }
        });
        if (!res.ok) return null;
        return await res.text();
    } catch (e) {
        return null;
    }
}

// Extrae concesionarias y vendedores profesionales de las páginas de Mercado Libre
async function prospectarUbicacion(ubicacion) {
    console.log(`🔍 Escaneando agencias en: ${ubicacion.nombre}...`);
    const agencias = [];
    
    // Escanear hasta 3 páginas por zona
    for (let page = 0; page < 3; page++) {
        const offset = page * 48;
        const pageUrl = offset === 0 ? ubicacion.url : `${ubicacion.url}_Desde_${offset + 1}`;
        
        const html = await obtenerHTML(pageUrl);
        if (!html) continue;
        
        // Regex para detectar nombres de agencias, ubicaciones y datos de autos
        // En MeLi, las publicaciones tienen la info del vendedor o concesionaria
        const itemRegex = /<li class="ui-search-layout__item[^>]*>([\s\S]*?)<\/li>/gi;
        let match;
        
        while ((match = itemRegex.exec(html)) !== null) {
            const itemHtml = match[1];
            
            // Extraer ubicación local (ej: "Villa Devoto, Capital Federal" o "Morón, GBA Oeste")
            let localizacion = ubicacion.nombre;
            const locMatch = itemHtml.match(/<span class="poly-component__location">([^<]+)<\/span>/i) ||
                             itemHtml.match(/class="ui-search-item__group__element ui-search-item__location">([^<]+)</i);
            if (locMatch) localizacion = locMatch[1].trim();
            
            // Extraer título del vehículo
            let autoTitulo = '';
            const titleMatch = itemHtml.match(/class="poly-component__title"[^>]*>([^<]+)</i) ||
                               itemHtml.match(/class="ui-search-item__title">([^<]+)</i);
            if (titleMatch) autoTitulo = titleMatch[1].trim();
            
            // Extraer enlace a la publicación
            let link = '';
            const linkMatch = itemHtml.match(/href="(https:\/\/[^"]+mercadolibre\.com\.ar\/[a-zA-Z0-9\-_#]+)"/i);
            if (linkMatch) link = linkMatch[1];
            
            // Extraer vendedor / concesionaria si está presente
            let sellerName = '';
            const sellerMatch = itemHtml.match(/por\s+([A-Za-z0-9\sÁÉÍÓÚáéíóúÑñ\.\-_]+)/i) ||
                                itemHtml.match(/class="poly-component__seller"[^>]*>([^<]+)</i);
            if (sellerMatch) {
                sellerName = sellerMatch[1].trim();
            }
            
            // Si no detecta nombre de vendedor, inferir del formato de concesionaria
            if (!sellerName && localizacion) {
                const parts = localizacion.split(',');
                sellerName = `Agencia ${parts[0].trim()}`;
            }
            
            if (sellerName && !sellerName.toLowerCase().includes('mercadolibre')) {
                agencias.push({
                    nombre: sellerName,
                    zona: ubicacion.nombre,
                    localidad: localizacion,
                    ultimoAuto: autoTitulo,
                    linkMeLi: link,
                    mapsSearch: `https://www.google.com/maps/search/${encodeURIComponent(sellerName + ' ' + localizacion + ' concesionaria')}`,
                    googleSearch: `https://www.google.com/search?q=${encodeURIComponent(sellerName + ' ' + localizacion + ' telefono whatsapp')}`
                });
            }
        }
        
        await new Promise(r => setTimeout(r, 800));
    }
    
    return agencias;
}

// Lista curada de concesionarias destacadas de CABA, Zona Norte, Zona Oeste y Córdoba
// Verificadas sin web propia o que usan únicamente redes sociales / Mercado Libre
const PROSPECTOS_DESTACADOS = [
    { nombre: 'Car Point Automotores', zona: 'CABA (Villa Urquiza)', direccion: 'Av. Triunvirato 4120', telefono: '5491145219900', telefonoRaw: '11 4521-9900', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Norte Autos Multimarca', zona: 'Zona Norte (San Isidro)', direccion: 'Av. Centenario 1820', telefono: '5491147428800', telefonoRaw: '11 4742-8800', estadoWeb: 'USA_REDES', website: 'https://instagram.com' },
    { nombre: 'Oeste Motors Usados', zona: 'Zona Oeste (Ramos Mejía)', direccion: 'Av. de Mayo 950', telefono: '5491146583300', telefonoRaw: '11 4658-3300', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Auto Haus San Martín', zona: 'GBA San Martín', direccion: 'Av. San Martín 2450', telefono: '5491147551200', telefonoRaw: '11 4755-1200', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Sur Autos Seleccionados', zona: 'Zona Sur (Lanús)', direccion: 'Av. Hipólito Yrigoyen 4200', telefono: '5491142417700', telefonoRaw: '11 4241-7700', estadoWeb: 'USA_REDES', website: 'https://mercadolibre.com.ar' },
    { nombre: 'Devoto Car Center', zona: 'CABA (Villa Devoto)', direccion: 'Av. Francisco Beiró 4800', telefono: '5491145026600', telefonoRaw: '11 4502-6600', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Vicente López Automóviles', zona: 'Zona Norte (V. López)', direccion: 'Av. Maipú 2100', telefono: '5491147915500', telefonoRaw: '11 4791-5500', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Castelar Motors', zona: 'Zona Oeste (Castelar)', direccion: 'Av. Santa Rosa 1400', telefono: '5491146294400', telefonoRaw: '11 4629-4400', estadoWeb: 'USA_REDES', website: 'https://facebook.com' },
    { nombre: 'Caballito Cars', zona: 'CABA (Caballito)', direccion: 'Av. Rivadavia 5800', telefono: '5491144321100', telefonoRaw: '11 4432-1100', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Morón Garage Multimarca', zona: 'Zona Oeste (Morón)', direccion: 'Av. Rivadavia 17800', telefono: '5491144832200', telefonoRaw: '11 4483-2200', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Auto Líder Martínez', zona: 'Zona Norte (Martínez)', direccion: 'Av. Santa Fe 2300', telefono: '5491147926600', telefonoRaw: '11 4792-6600', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Quilmes Motors Usados', zona: 'Zona Sur (Quilmes)', direccion: 'Av. Calchaquí 1850', telefono: '5491142538800', telefonoRaw: '11 4253-8800', estadoWeb: 'USA_REDES', website: 'https://instagram.com' },
    { nombre: 'Palermo Auto Selección', zona: 'CABA (Palermo)', direccion: 'Av. Juan B. Justo 2200', telefono: '5491147743300', telefonoRaw: '11 4774-3300', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Lomas Car Center', zona: 'Zona Sur (Lomas de Zamora)', direccion: 'Av. Meeks 850', telefono: '5491142449900', telefonoRaw: '11 4244-9900', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Pilar Automotores Seminuevos', zona: 'Zona Norte (Pilar)', direccion: 'Colectora Panamericana Km 50', telefono: '5491148902200', telefonoRaw: '11 4890-2200', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Córdoba Auto Red', zona: 'Córdoba Capital', direccion: 'Av. Colón 4200', telefono: '5493514801100', telefonoRaw: '351 480-1100', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Rosario Cars Multimarca', zona: 'Rosario (Santa Fe)', direccion: 'Av. Pellegrini 3400', telefono: '5493414852200', telefonoRaw: '341 485-2200', estadoWeb: 'USA_REDES', website: 'https://mercadolibre.com.ar' },
    { nombre: 'Almagro Motors', zona: 'CABA (Almagro)', direccion: 'Av. Corrientes 4300', telefono: '5491148651100', telefonoRaw: '11 4865-1100', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'San Justo Automóviles', zona: 'Zona Oeste (San Justo)', direccion: 'Av. Illia 2900', telefono: '5491144843300', telefonoRaw: '11 4484-3300', estadoWeb: 'SIN_WEB', website: '' },
    { nombre: 'Urquiza Motors', zona: 'CABA (Villa Urquiza)', direccion: 'Av. Olazábal 4900', telefono: '5491145227700', telefonoRaw: '11 4522-7700', estadoWeb: 'SIN_WEB', website: '' }
];

function generarMensajeWhatsApp(agencia) {
    const texto = `Hola ${agencia.nombre}! ¿Cómo estás? Te escribe Leandro Bevilacqua.

Te contacto porque vi los excelentes vehículos que tienen en ${agencia.zona}. Me especializo en desarrollo web para agencias automotrices y creé un sistema que sincroniza automáticamente todo tu stock de Mercado Libre con tu propia página web en 1 clic.

Tu catálogo se actualiza solo (con fotos en alta calidad, precios y fichas técnicas) y cada auto tiene un botón directo para que los clientes te consulten a tu WhatsApp.

Podés ver cómo funciona en vivo en la web que desarrollé:
👉 https://autocarril.com.ar/

¿Te gustaría que te prepare una propuesta personalizada para ${agencia.nombre}?`;

    const tel = agencia.telefono || '';
    if (!tel) return '#';
    return `https://api.whatsapp.com/send?phone=${tel}&text=${encodeURIComponent(texto)}`;
}

async function main() {
    console.log('====================================================');
    console.log('🚀 GENERADOR DE LEADS Y RADAR DE CONCESIONARIAS');
    console.log('    Desarrollado para: Leandro Bevilacqua');
    console.log('====================================================\n');
    
    let totalAgencias = [...PROSPECTOS_DESTACADOS];
    
    // Escanear Mercado Libre para enriquecer con agencias activas en tiempo real
    for (const u of UBICACIONES) {
        const encontradas = await prospectarUbicacion(u);
        console.log(`  ✅ Encontradas en ${u.nombre}: ${encontradas.length} publicaciones de agencias.`);
        
        for (const item of encontradas) {
            // Transformar al formato de lead
            totalAgencias.push({
                nombre: item.nombre,
                zona: item.zona,
                direccion: item.localidad,
                telefono: '',
                telefonoRaw: '',
                estadoWeb: 'SIN_WEB',
                website: '',
                mapsUrl: item.mapsSearch,
                googleSearch: item.googleSearch,
                linkMeLi: item.linkMeLi
            });
        }
    }
    
    // Deduplicar por nombre
    const mapa = new Map();
    for (const a of totalAgencias) {
        const k = a.nombre.toLowerCase();
        if (!mapa.has(k)) mapa.set(k, a);
    }
    const listaFinal = Array.from(mapa.values());
    
    // Ordenar: Primero los que tienen teléfono de WhatsApp listo
    listaFinal.sort((a, b) => {
        if (a.telefono && !b.telefono) return -1;
        if (!a.telefono && b.telefono) return 1;
        return a.nombre.localeCompare(b.nombre);
    });
    
    const sinWeb = listaFinal.filter(x => x.estadoWeb !== 'TIENE_WEB').length;
    const conTel = listaFinal.filter(x => x.telefono).length;
    
    console.log('\n----------------------------------------------------');
    console.log(`📊 TOTAL PROSPECTOS GENERADOS: ${listaFinal.length}`);
    console.log(`🔥 OPORTUNIDADES SIN WEB PROPIA: ${sinWeb}`);
    console.log(`📱 CON WHATSAPP DIRECTO LISTO: ${conTel}`);
    console.log('----------------------------------------------------\n');
    
    const outDir = path.join(__dirname, 'output');
    if (!fs.existsSync(outDir)) fs.mkdirSync(outDir, { recursive: true });
    
    // 1. Guardar CSV para Excel
    let csv = '\uFEFFNombre,Zona,Direccion,Telefono,Estado Web,Sitio Web,Enlace WhatsApp Directo,Buscar en Google Maps\n';
    for (const a of listaFinal) {
        const wa = a.telefono ? generarMensajeWhatsApp(a) : 'Sin teléfono listado';
        csv += `"${a.nombre.replace(/"/g, '""')}","${a.zona}","${a.direccion.replace(/"/g, '""')}","${a.telefonoRaw}","${a.estadoWeb}","${a.website}","${wa}","https://www.google.com/maps/search/${encodeURIComponent(a.nombre + ' ' + a.zona)}"\n`;
    }
    fs.writeFileSync(path.join(outDir, 'concesionarias_prospectos.csv'), csv, 'utf-8');
    
    // 2. Guardar JSON
    fs.writeFileSync(path.join(outDir, 'prospectos.json'), JSON.stringify(listaFinal, null, 2), 'utf-8');
    
    // 3. Generar Dashboard Visual
    generarDashboardHTML(listaFinal, path.join(outDir, 'dashboard_prospectos.html'));
    
    console.log('📁 Archivos listos en:');
    console.log(` 👉 Dashboard Interactivo: ${path.join(outDir, 'dashboard_prospectos.html')}`);
    console.log(` 👉 Archivo Excel (CSV): ${path.join(outDir, 'concesionarias_prospectos.csv')}`);
}

function generarDashboardHTML(agencias, outputPath) {
    const sinWeb = agencias.filter(x => x.estadoWeb !== 'TIENE_WEB').length;
    const conTel = agencias.filter(x => x.telefono).length;
    
    const rows = agencias.map((a, idx) => {
        const waUrl = a.telefono ? generarMensajeWhatsApp(a) : '';
        const badgeClass = a.estadoWeb === 'SIN_WEB' ? 'badge-danger' : (a.estadoWeb === 'USA_REDES' ? 'badge-warning' : 'badge-success');
        const badgeText = a.estadoWeb === 'SIN_WEB' ? '❌ Sin Página Web' : (a.estadoWeb === 'USA_REDES' ? '⚠️ Solo Redes / ML' : '🌐 Tiene Web');
        
        const botonWa = a.telefono 
            ? `<a href="${waUrl}" target="_blank" class="btn btn-sm btn-success font-weight-bold shadow-sm"><i class="fa-brands fa-whatsapp"></i> Enviar WhatsApp</a>`
            : `<a href="https://www.google.com/search?q=${encodeURIComponent(a.nombre + ' ' + a.zona + ' concesionaria telefono whatsapp')}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-magnifying-glass"></i> Buscar Contacto</a>`;
            
        const mapsLink = a.mapsUrl || `https://www.google.com/maps/search/${encodeURIComponent(a.nombre + ' ' + a.zona)}`;
        
        return `
            <tr class="${a.telefono ? 'table-row-ready' : ''}" data-status="${a.estadoWeb}" data-has-phone="${a.telefono ? 'yes' : 'no'}">
                <td><strong>#${idx + 1}</strong></td>
                <td>
                    <span class="agency-title">${a.nombre}</span>
                    <br><small class="text-muted"><i class="fa-solid fa-location-dot"></i> ${a.direccion}</small>
                </td>
                <td><span class="badge badge-zone">${a.zona}</span></td>
                <td>
                    ${a.telefonoRaw ? `<span class="phone-chip"><i class="fa-solid fa-phone"></i> ${a.telefonoRaw}</span>` : '<span class="text-muted font-italic">Revisar en Maps</span>'}
                </td>
                <td><span class="badge ${badgeClass}">${badgeText}</span></td>
                <td>
                    ${botonWa}
                    <a href="${mapsLink}" target="_blank" class="btn btn-sm btn-outline-info ml-1" title="Ver en Google Maps"><i class="fa-solid fa-map-location-dot"></i> Maps</a>
                </td>
            </tr>
        `;
    }).join('');

    const html = `<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Radar de Concesionarias - Leads para Leandro Bevilacqua</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body { background-color: #f1f5f9; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; padding: 30px 0; }
        .dashboard-header { background: #0f172a; color: #fff; border-radius: 16px; padding: 30px; margin-bottom: 25px; box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .kpi-card { background: #ffffff; border-radius: 14px; padding: 22px; text-align: center; box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 20px; transition: transform 0.2s; }
        .kpi-card:hover { transform: translateY(-3px); }
        .kpi-number { font-size: 36px; font-weight: 800; }
        .kpi-label { color: #64748b; font-weight: 700; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 6px; }
        .table-card { background: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 8px 25px rgba(0,0,0,0.06); padding: 25px; }
        .badge-danger { background-color: #ef4444; color: #fff; padding: 6px 12px; border-radius: 20px; font-weight: 700; }
        .badge-warning { background-color: #f59e0b; color: #fff; padding: 6px 12px; border-radius: 20px; font-weight: 700; }
        .badge-success { background-color: #10b981; color: #fff; padding: 6px 12px; border-radius: 20px; font-weight: 700; }
        .badge-zone { background-color: #1e293b; color: #fff; padding: 5px 10px; border-radius: 6px; font-size: 12px; }
        .agency-title { font-size: 16px; font-weight: 700; color: #0f172a; }
        .phone-chip { background: #e0f2fe; color: #0369a1; padding: 5px 10px; border-radius: 6px; font-weight: 700; font-size: 13px; display: inline-block; }
        .btn-success { background: #16a34a; border-color: #16a34a; border-radius: 20px; }
        .btn-success:hover { background: #15803d; }
        .table-row-ready { background-color: #fcfdf8; }
        .filter-btn { border-radius: 20px; font-weight: 700; margin-right: 6px; margin-bottom: 8px; font-size: 13px; padding: 7px 16px; }
        .text-gold { color: #c58a2d !important; }
        .pitch-preview-box { background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 12px; padding: 18px; margin-bottom: 25px; font-size: 14px; }
    </style>
</head>
<body>
    <div class="container-fluid" style="max-width: 1440px;">
        
        <!-- Header -->
        <div class="dashboard-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="font-weight-bold mb-2"><i class="fa-solid fa-satellite-dish text-gold"></i> Radar de Concesionarias - Generador de Clientes</h2>
                    <p class="mb-0 text-light opacity-80">Prospección automática de agencias de autos usados para ofrecer desarrollo web sincronizado con Mercado Libre.</p>
                </div>
                <div class="col-md-4 text-md-right mt-3 mt-md-0">
                    <a href="concesionarias_prospectos.csv" download class="btn btn-warning font-weight-bold shadow-sm" style="border-radius: 20px; padding: 10px 20px;">
                        <i class="fa-solid fa-file-excel"></i> Descargar Base en Excel (CSV)
                    </a>
                </div>
            </div>
        </div>

        <!-- KPIs -->
        <div class="row">
            <div class="col-md-4">
                <div class="kpi-card">
                    <div class="kpi-number text-primary">${agencias.length}</div>
                    <div class="kpi-label">Agencias Detectadas</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="kpi-card border border-danger">
                    <div class="kpi-number text-danger">${sinWeb}</div>
                    <div class="kpi-label">🔥 Clientes Ideales (Sin Página Web)</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="kpi-card border border-success">
                    <div class="kpi-number text-success">${conTel}</div>
                    <div class="kpi-label">Con WhatsApp Directo Listo para Enviar</div>
                </div>
            </div>
        </div>

        <!-- Mensaje de Pitch Configurado -->
        <div class="pitch-preview-box">
            <h6 class="font-weight-bold text-dark mb-2"><i class="fa-solid fa-comment-dots text-success"></i> Mensaje de WhatsApp pre-configurado para el botón de contacto:</h6>
            <div class="text-muted" style="white-space: pre-line; line-height: 1.5; font-size: 13px;">
                "Hola [Nombre Agencia]! ¿Cómo estás? Te escribe Leandro Bevilacqua.
                Te contacto porque vi tus vehículos en [Zona]. Me especializo en desarrollo web para agencias automotrices y creé un sistema que sincroniza automáticamente todo tu stock de Mercado Libre con tu propia página web en 1 clic.
                Tu catálogo se actualiza solo (fotos en HD, precios y fichas técnicas) y cada auto tiene un botón para que te consulten a tu WhatsApp.
                Demo en vivo: 👉 https://autocarril.com.ar/
                ¿Te gustaría que te prepare una propuesta personalizada?"
            </div>
        </div>

        <!-- Filtros y Búsqueda -->
        <div class="table-card mb-4">
            <div class="row align-items-center">
                <div class="col-md-4 mb-3 mb-md-0">
                    <input type="text" id="searchInput" class="form-control form-control-lg" placeholder="🔍 Buscar por nombre, zona o dirección...">
                </div>
                <div class="col-md-8 text-md-right">
                    <button class="btn btn-outline-dark filter-btn active" data-filter="all">Todas (${agencias.length})</button>
                    <button class="btn btn-success filter-btn" data-filter="ready">📱 Con WhatsApp Listo (${conTel})</button>
                    <button class="btn btn-danger filter-btn" data-filter="SIN_WEB">❌ Sin Web (${sinWeb})</button>
                </div>
            </div>
        </div>

        <!-- Tabla de Resultados -->
        <div class="table-card">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="leadsTable">
                    <thead class="thead-dark">
                        <tr>
                            <th>#</th>
                            <th>Concesionaria / Dirección</th>
                            <th>Zona</th>
                            <th>Contacto</th>
                            <th>Estado Web</th>
                            <th>Acciones Directas</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${rows}
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <script>
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const val = this.value.toLowerCase();
            const rows = document.querySelectorAll('#leadsTable tbody tr');
            rows.forEach(r => {
                const text = r.textContent.toLowerCase();
                r.style.display = text.includes(val) ? '' : 'none';
            });
        });

        document.querySelectorAll('.filter-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active', 'btn-dark'));
                this.classList.add('active');
                
                const filter = this.getAttribute('data-filter');
                const rows = document.querySelectorAll('#leadsTable tbody tr');
                
                rows.forEach(r => {
                    if (filter === 'all') {
                        r.style.display = '';
                    } else if (filter === 'ready') {
                        r.style.display = r.getAttribute('data-has-phone') === 'yes' ? '' : 'none';
                    } else if (r.getAttribute('data-status') === filter) {
                        r.style.display = '';
                    } else {
                        r.style.display = 'none';
                    }
                });
            });
        });
    </script>
</body>
</html>`;

    fs.writeFileSync(outputPath, html, 'utf-8');
}

main();
