<!DOCTYPE html>
<html lang="es">
<head>

    <?php include("secciones/head/head.php"); ?>

</head><!--/head-->

<body id="home" class="homepage">

    <?php include("secciones/header/header.php"); ?>

    <?php include("secciones/features/features.php"); ?>

    <?php include("secciones/galeria/galeria.php"); ?>

    <?php include("secciones/contact/contact.php"); ?>

    <?php include("secciones/footer/footer.php"); ?>

    <!-- Botón Flotante de WhatsApp para Móviles y Escritorio -->
    <a href="https://api.whatsapp.com/send?phone=541139359902&text=Hola%20Autocarril!%20Vengo%20de%20la%20web%20y%20quiero%20hacer%20una%20consulta." target="_blank" class="floating-whatsapp-btn" title="Chatear por WhatsApp" aria-label="WhatsApp">
        <i class="fa-brands fa-whatsapp"></i>
        <span class="floating-wa-tooltip">¡Consultanos por WhatsApp!</span>
    </a>

    <!-- Scripts -->
    <script src="js/jquery.js"></script>
    <script src="js/bootstrap.min.js"></script>
    <script src="js/owl.carousel.min.js"></script>
    <script src="js/mousescroll.js"></script>
    <script src="js/smoothscroll.js"></script>
    <script src="js/jquery.prettyPhoto.js"></script>
    <script src="js/jquery.isotope.min.js"></script>
    <script src="js/jquery.inview.min.js"></script>
    <script src="js/wow.min.js"></script>
    <script src="js/main.js"></script>
    
    <!-- Script de búsqueda en vivo en catálogo -->
    <script>
    $(document).ready(function(){
        var $searchInput = $('#car-search-input');
        var $clearBtn = $('#car-search-clear');
        var $carsGrid = $('#cars-grid');
        var $noCarsMatch = $('#no-cars-match');
        
        $searchInput.on('keyup input', function(){
            var query = $(this).val().toLowerCase().trim();
            if (query.length > 0) {
                $clearBtn.show();
            } else {
                $clearBtn.hide();
            }
            
            var visibleCount = 0;
            $('.portfolio-item').each(function(){
                var title = $(this).data('title') || '';
                var brand = $(this).data('brand') || '';
                var textContent = $(this).text().toLowerCase();
                
                if (title.indexOf(query) !== -1 || brand.indexOf(query) !== -1 || textContent.indexOf(query) !== -1) {
                    $(this).show();
                    visibleCount++;
                } else {
                    $(this).hide();
                }
            });
            
            if (visibleCount === 0) {
                $noCarsMatch.show();
            } else {
                $noCarsMatch.hide();
            }
        });
        
        $clearBtn.on('click', function(){
            $searchInput.val('').trigger('input');
            $searchInput.focus();
        });
        
        $('#reset-search-link').on('click', function(e){
            e.preventDefault();
            $searchInput.val('').trigger('input');
            $('.portfolio-filter a[data-filter="*"]').trigger('click');
        });
    });
    </script>
</body>
</html>