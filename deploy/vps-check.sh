#!/usr/bin/env bash
# M3een: READ-ONLY check of a VPS that already runs another site.
# It changes nothing: no installs, no restarts, no config edits.
# Run:  bash vps-check.sh > vps-report.txt 2>&1   then send vps-report.txt (it has no passwords).
s() { echo; echo "===== $1"; }
s "System";        hostnamectl 2>/dev/null || uname -a; cat /etc/os-release 2>/dev/null | head -3; uptime
s "CPU";           nproc; grep -m1 'model name' /proc/cpuinfo
s "Memory";        free -h
s "Disk";          df -h -x tmpfs -x devtmpfs -x overlay
s "Load (5s)";     top -b -n1 | head -15
s "Top memory";    ps -eo pid,user,comm,%mem,%cpu,rss --sort=-rss | head -15
s "Listening ports (who owns 80/443?)"; (sudo -n ss -tlnp 2>/dev/null || ss -tlnp)
s "Web servers / panels"; for x in nginx apache2 httpd caddy traefik litespeed lshttpd openlitespeed; do pgrep -x $x >/dev/null && echo "running: $x"; done
  ls -d /usr/local/cpanel /usr/local/psa /usr/local/CyberCP /usr/local/hestia /usr/local/vesta /www/server/panel /opt/cloudpanel /etc/coolify 2>/dev/null
s "nginx sites";   ls /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null; nginx -T 2>/dev/null | grep -E '^\s*(server_name|listen)' | sort -u | head -40
s "Docker";        docker --version 2>/dev/null || echo "docker not installed"; docker compose version 2>/dev/null
  docker ps --format 'table {{.Names}}\t{{.Image}}\t{{.Ports}}\t{{.Status}}' 2>/dev/null
  docker stats --no-stream --format 'table {{.Name}}\t{{.CPUPerc}}\t{{.MemUsage}}' 2>/dev/null
s "Networks (M3een wants 172.31.250.0/24 and local port 8443)"; ip -4 route; docker network inspect $(docker network ls -q 2>/dev/null) --format "{{.Name}} {{range .IPAM.Config}}{{.Subnet}} {{end}}" 2>/dev/null; ss -tln | grep -q ":8443 " && echo "port 8443 IN USE" || echo "port 8443 free"
s "Databases";     for x in postgres mysqld mariadbd redis-server mongod; do pgrep -x $x >/dev/null && echo "running: $x"; done
  (ss -tln | grep -E ':(5432|3306|6379|27017)\b') 2>/dev/null
s "Firewall";      (sudo -n ufw status 2>/dev/null || echo "ufw: need sudo or not installed")
s "Done";          date -u
