// ============================================================
// VOLARY — PM2: menjalankan PHP-FPM sebagai runtime PHP.
// Jangan dijalankan manual; pakai ./build.sh (yang mengisi env
// SMT_DB_* & OSS_* dari file .env & membuat php-fpm.conf).
// ============================================================
const dataDir = process.env.VOLARY_DATA_DIR || "/var/lib/volary";

// Hanya kredensial DB & OSS yang diteruskan ke runtime (bukan SMT_ADMIN_PASSWORD_HASH).
const env = Object.fromEntries(
  Object.entries(process.env).filter(([k]) => k.startsWith("SMT_DB_") || k.startsWith("OSS_"))
);

module.exports = {
  apps: [
    {
      name: "volary-php",
      script: process.env.PHP_FPM_BIN || "php-fpm",
      args: ["--nodaemonize", "--fpm-config", `${dataDir}/php-fpm.conf`],
      interpreter: "none",
      exec_mode: "fork",
      autorestart: true,
      max_restarts: 10,
      restart_delay: 2000,
      kill_signal: "SIGQUIT", // SIGQUIT = graceful shutdown di PHP-FPM
      kill_timeout: 15000,
      out_file: `${dataDir}/logs/pm2-out.log`,
      error_file: `${dataDir}/logs/pm2-error.log`,
      env,
    },
  ],
};
