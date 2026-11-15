#!/bin/bash

# Build the WordPress.org zip for Scripts + Pixels AI Assistant.
# The zip folder is the plugin slug, whichever directory this repo lives in.

PLUGIN_NAME="scriptsandpixels-ai-assistant"
PLUGIN_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
BUILD_DIR="$PLUGIN_DIR/build-wp-org"
PLUGIN_FILE="$PLUGIN_DIR/${PLUGIN_NAME}.php"

VERSION=$(grep -i "Version:" "$PLUGIN_FILE" | head -1 | sed -e 's/.*[Vv]ersion:[[:space:]]*\([0-9.]*\).*/\1/' | tr -d '\r\n ')

if [ -z "$VERSION" ]; then
	echo "Error: Could not extract version from plugin header."
	exit 1
fi

ZIP_NAME="${PLUGIN_NAME}-${VERSION}-wp-org.zip"

GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

echo -e "${GREEN}Building WordPress.org version of ${PLUGIN_NAME} v${VERSION}...${NC}"

rm -rf "$BUILD_DIR"
mkdir -p "$BUILD_DIR/$PLUGIN_NAME"

cp "$PLUGIN_FILE" "$BUILD_DIR/$PLUGIN_NAME/"
cp "$PLUGIN_DIR/uninstall.php" "$BUILD_DIR/$PLUGIN_NAME/"
cp "$PLUGIN_DIR/readme.txt" "$BUILD_DIR/$PLUGIN_NAME/"
cp "$PLUGIN_DIR/LICENSE" "$BUILD_DIR/$PLUGIN_NAME/"

cp -r "$PLUGIN_DIR/includes" "$BUILD_DIR/$PLUGIN_NAME/"
cp -r "$PLUGIN_DIR/blocks" "$BUILD_DIR/$PLUGIN_NAME/"
cp -r "$PLUGIN_DIR/assets" "$BUILD_DIR/$PLUGIN_NAME/"
cp -r "$PLUGIN_DIR/knowledge" "$BUILD_DIR/$PLUGIN_NAME/"
cp -r "$PLUGIN_DIR/languages" "$BUILD_DIR/$PLUGIN_NAME/"

# Theme notes shipped with the copied UI. Not part of the plugin.
rm -f "$BUILD_DIR/$PLUGIN_NAME/assets/assistant/README.md"
rm -f "$BUILD_DIR/$PLUGIN_NAME/assets/assistant/BACKEND-SPEC.md"
rm -rf "$BUILD_DIR/$PLUGIN_NAME/wp-assets"

find "$BUILD_DIR/$PLUGIN_NAME" -name ".DS_Store" -delete
find "$BUILD_DIR/$PLUGIN_NAME" -name "*.log" -delete
find "$BUILD_DIR/$PLUGIN_NAME" -name ".git*" -delete
find "$BUILD_DIR/$PLUGIN_NAME" -name "build-wp-org.sh" -delete

cd "$BUILD_DIR"
zip -r "$ZIP_NAME" "$PLUGIN_NAME" -x "*.DS_Store" "*.log" ".git*" "*.bak" "*/wp-assets/*" > /dev/null
mv "$ZIP_NAME" "$PLUGIN_DIR/"
rm -rf "$BUILD_DIR"

echo -e "${GREEN}WordPress.org build complete.${NC}"
echo -e "${YELLOW}Plugin zip: $PLUGIN_DIR/$ZIP_NAME${NC}"
echo -e "${YELLOW}Version: ${VERSION}${NC}"
echo ""
echo "Banners and icons: commit wp-assets/ to SVN assets/ only (see SVN-UPLOAD.md)."
