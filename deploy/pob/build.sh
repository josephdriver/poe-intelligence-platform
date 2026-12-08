#!/bin/sh
set -eu
fetch_repo() {
    git init -q "$2"
    git -C "$2" remote add origin "$1"
    git -C "$2" fetch -q --depth 1 --filter=blob:none origin "$3"
}
fetch_repo https://github.com/LuaJIT/LuaJIT jit 2460b3ff93a1c955de3d62cfc825de7d68dc272e
git -C jit checkout -q FETCH_HEAD
make -s -j2 -C jit
mkdir -p /jail/bin /jail/lib/lua
cp jit/src/luajit /jail/bin/
fetch_repo https://github.com/starwing/luautf8 utf8 a845c5b7f89995b7e1f10e34608fd2fa37ea9d87
git -C utf8 checkout -q FETCH_HEAD
cc -O2 -shared -fPIC -Ijit/src utf8/lutf8lib.c -o /jail/lib/lua/lua-utf8.so
for file in /jail/bin/luajit /jail/lib/lua/lua-utf8.so; do
    ldd "$file" | awk '/=> \// { print $3 } /^\s*\// { print $1 }' | while read -r library; do cp -L --parents "$library" /jail; done
done
# Include the interpreter named by the ELF header on either architecture.
ldd /jail/bin/luajit | awk '$1 ~ /^\// {print $1}' | while read -r library; do cp -L --parents "$library" /jail; done
engine() {
    fetch_repo "https://github.com/PathOfBuildingCommunity/$2" "$1" "$3"
    git -C "$1" sparse-checkout init --no-cone
    git -C "$1" sparse-checkout set --no-cone '/src/**' '/runtime/lua/**' '!*.png' '!*.jpg' '!*.dds'
    git -C "$1" checkout -q FETCH_HEAD
    mkdir "/jail/$1"
    mv "$1/src" "$1/runtime" "/jail/$1/"
}
engine poe1 PathOfBuilding 55021d35f0c4c60a34a5abc3408966fe219a4174
engine poe2 PathOfBuilding-PoE2 85a2b8dbe5b4cfe7b9cd13f5b0e7bf61b64f3326
