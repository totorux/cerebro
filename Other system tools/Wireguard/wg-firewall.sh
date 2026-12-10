#!/bin/bash
set -e
iptables -D FORWARD -i wg0 -j WG-FILTER 2>/dev/null || true
iptables -F WG-FILTER 2>/dev/null || true
iptables -X WG-FILTER 2>/dev/null || true
iptables -N WG-FILTER
iptables -A FORWARD -i wg0 -j WG-FILTER
