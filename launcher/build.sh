#!/bin/sh
# Compile le launcher (Java 8+) en un seul fichier : build/launcher.jar, avec Gson inclus.
# Usage : ./build.sh   (nécessite un JDK ; Maven n'est pas utile)
set -e
cd "$(dirname "$0")"

GSON=lib/gson-2.10.1.jar
if [ ! -f "$GSON" ]; then
  mkdir -p lib
  curl -sfL -o "$GSON" https://repo1.maven.org/maven2/com/google/code/gson/gson/2.10.1/gson-2.10.1.jar
fi

rm -rf build/classes build/launcher.jar
mkdir -p build/classes
javac --release 8 -Xlint:all,-serial,-options -encoding UTF-8 -cp "$GSON" -d build/classes $(find src/main/java -name '*.java')
cp -R src/main/resources/. build/classes/
# Gson dans le même jar : un double-clic suffit pour lancer le launcher
(cd build/classes && jar xf "../../$GSON" com && rm -rf META-INF)
printf 'Main-Class: fr.thelastworld.launcher.Launcher\n' > build/manifest.txt
jar cfm build/launcher.jar build/manifest.txt -C build/classes .
rm -rf build/classes build/manifest.txt

# Copie téléchargeable depuis le site (public/download/, envoyé par FTP sur IONOS)
cp build/launcher.jar ../public/download/TheLastWorld-Launcher.jar
echo "build/launcher.jar et public/download/TheLastWorld-Launcher.jar prêts."
