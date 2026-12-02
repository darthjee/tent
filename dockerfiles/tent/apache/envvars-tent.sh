# Tent: validate TENT_ACCESS_LOG_FORMAT (presets only).
case "${TENT_ACCESS_LOG_FORMAT:-}" in
  ""|safe) export TENT_ACCESS_LOG_FORMAT=safe ;;
  combined) export TENT_ACCESS_LOG_FORMAT ;;
  *) echo "TENT_ACCESS_LOG_FORMAT: invalid preset '${TENT_ACCESS_LOG_FORMAT}' (accepted: safe, combined)" >&2; exit 1 ;;
esac
# Tent: validate TENT_ERROR_LOG_FORMAT (presets only).
case "${TENT_ERROR_LOG_FORMAT:-}" in
  ""|safe) export TENT_ERROR_LOG_FORMAT=safe ;;
  stock) export TENT_ERROR_LOG_FORMAT ;;
  *) echo "TENT_ERROR_LOG_FORMAT: invalid preset '${TENT_ERROR_LOG_FORMAT}' (accepted: safe, stock)" >&2; exit 1 ;;
esac
