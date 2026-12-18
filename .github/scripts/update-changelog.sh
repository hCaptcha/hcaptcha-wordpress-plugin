#!/bin/sh

set -eu

cd "$(dirname "$0")"

case "$(uname -s)" in
  # Use Windows command resolution so PHP launchers such as php.bat work.
  Windows_NT|MINGW*|MSYS*|CYGWIN*) MSYS2_ARG_CONV_EXCL='*' exec cmd.exe /d /c php update-changelog.php "$@" ;;
  *) exec php update-changelog.php "$@" ;;
esac
