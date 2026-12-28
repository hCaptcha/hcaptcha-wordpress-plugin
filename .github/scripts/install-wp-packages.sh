#!/usr/bin/env bash

# WP-CLI can install part of a batch before reporting a download error.
install_wp_packages() {
  local type=$1 delay slug status
  local -a options=() missing
  shift
  if [[ ${1:-} == --version=* ]]; then
    options+=("$1")
    shift
  fi

  (( $# )) || return 0

  for delay in 0 5 15 30 60; do
    if (( delay )); then
      echo "::warning::Retrying $type downloads in ${delay}s: $*"
      sleep "$delay"
    fi

    status=0
    wp "$type" install "$@" "${options[@]}" || status=$?
    missing=()
    for slug in "$@"; do
      wp "$type" is-installed "$slug" || missing+=("$slug")
    done

    if (( ${#missing[@]} == 0 )); then
      return "$status"
    fi
    set -- "${missing[@]}"
  done

  echo "::error::Failed to install required $type packages: $*"
  return 1
}
