from pathlib import Path

path = Path("database.sql")
content = path.read_text(encoding="utf-8", errors="replace")

old_services = """CREATE TABLE `services_turbootp` (
  `id` int(11) NOT NULL,
  `service_id` varchar(100) DEFAULT NULL,
  `service_name` varchar(255) DEFAULT NULL,
  `price_provider` bigint(20) DEFAULT NULL,
  `price` bigint(20) DEFAULT NULL,
  `profit` bigint(20) DEFAULT NULL,
  `service_update` date DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;"""

new_services = """CREATE TABLE `services_turbootp` (
  `id` int(11) NOT NULL,
  `service_id` varchar(100) DEFAULT NULL,
  `service_name` varchar(255) DEFAULT NULL,
  `price_provider` bigint(20) DEFAULT NULL,
  `price` bigint(20) DEFAULT NULL,
  `profit` bigint(20) DEFAULT NULL,
  `stock` int(11) NOT NULL DEFAULT 0,
  `number_id` varchar(100) DEFAULT NULL,
  `provider_id` varchar(100) DEFAULT NULL,
  `operator_id` varchar(100) DEFAULT NULL,
  `country_name` varchar(100) DEFAULT NULL,
  `service_update` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;"""

old_orders = """CREATE TABLE `orders_turbootp` (
  `id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `service_name` varchar(255) DEFAULT NULL,
  `number` varchar(20) DEFAULT NULL,
  `price` bigint(20) DEFAULT NULL,
  `profit` bigint(20) DEFAULT NULL,
  `status` varchar(50) DEFAULT NULL,
  `sms` varchar(100) DEFAULT NULL,
  `status_sms` int(11) NOT NULL,
  `last_sms` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;"""

new_orders = """CREATE TABLE `orders_turbootp` (
  `id` int(11) NOT NULL,
  `order_id` varchar(100) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `service_name` varchar(255) DEFAULT NULL,
  `operator_name` varchar(100) DEFAULT NULL,
  `country` varchar(100) DEFAULT NULL,
  `number` varchar(20) DEFAULT NULL,
  `price` bigint(20) DEFAULT NULL,
  `profit` bigint(20) DEFAULT NULL,
  `status` varchar(50) DEFAULT NULL,
  `sms` text DEFAULT NULL,
  `status_sms` int(11) NOT NULL,
  `last_sms` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;"""

if old_services in content:
    content = content.replace(old_services, new_services)
elif new_services not in content:
    raise SystemExit("Struktur services_turbootp tidak dikenali.")

if old_orders in content:
    content = content.replace(old_orders, new_orders)
elif new_orders not in content:
    raise SystemExit("Struktur orders_turbootp tidak dikenali.")

for table in ("riwayat_saldo", "user"):
    marker = f"CREATE TABLE `{table}`"
    start = content.find(marker)
    end = content.find(";", start)
    if start < 0 or end < 0:
        raise SystemExit(f"Tabel {table} tidak ditemukan.")
    block = content[start : end + 1]
    if "ENGINE=MyISAM" in block:
        content = content[:start] + block.replace("ENGINE=MyISAM", "ENGINE=InnoDB") + content[end + 1 :]

path.write_text(content, encoding="utf-8")
