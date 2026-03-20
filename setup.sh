#!/bin/bash
# ============================================================
# Itinerix — Setup inicial del repositorio
# Ejecutar UNA sola vez después de clonar
# ============================================================

echo "🚀 Configurando Itinerix..."

# Verificar que Git está instalado
if ! command -v git &> /dev/null; then
    echo "❌ Git no está instalado. Instálalo primero."
    exit 1
fi

# Configurar ramas
git checkout -b develop 2>/dev/null || git checkout develop
echo "✅ Rama develop lista"

# Crear archivo de configuración local (no va a Git)
if [ ! -f "wp-config-local.php" ]; then
    cp wp-config-local.example.php wp-config-local.php 2>/dev/null
    echo "⚠️  Edita wp-config-local.php con tus datos de BD local"
fi

echo ""
echo "============================================================"
echo "✅ Setup completo. Próximos pasos:"
echo ""
echo "1. Configura GitHub Secrets en:"
echo "   https://github.com/Esprizenshu/itinerix/settings/secrets/actions"
echo ""
echo "   Secrets necesarios:"
echo "   - FTP_HOST   → (ver panel Hostinger > FTP Accounts)"
echo "   - FTP_USER   → (usuario FTP)"
echo "   - FTP_PASS   → (contraseña FTP)"
echo "   - FTP_PATH   → /public_html/wp-content/plugins/"
echo ""
echo "2. Instala WP Local: https://localwp.com"
echo "3. Copia el plugin a tu WP local y actívalo"
echo "4. Para hacer deploy: git push origin main"
echo "============================================================"
