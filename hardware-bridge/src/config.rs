//! Settings, read from `bridge.toml` next to the program (or the path in `POS_BRIDGE_CONFIG`).

use serde::Deserialize;
use std::collections::BTreeMap;
use std::path::Path;

#[derive(Debug, Clone, Deserialize)]
#[serde(default)]
pub struct Config {
    /// Where to listen. Keep it on 127.0.0.1: only this computer should print.
    pub listen: String,
    /// When set, every request must carry it in the `X-Bridge-Token` header.
    pub token: Option<String>,
    /// Web origins allowed to call the bridge (`*` for any).
    pub allowed_origins: Vec<String>,
    pub printer: PrinterConfig,
    /// More printers by name, such as kitchen stations: `[printers.grill]`.
    pub printers: BTreeMap<String, PrinterConfig>,
    pub scale: Option<ScaleConfig>,
}

#[derive(Debug, Clone, Deserialize)]
#[serde(default)]
pub struct PrinterConfig {
    /// `network` (raw TCP, usually port 9100), `device` (a file such as /dev/usb/lp0 or \\.\COM3),
    /// `file` (append to a file, for testing) or `none`.
    pub kind: PrinterKind,
    pub target: String,
    /// Printable dots across the paper: 576 for 80 mm, 384 for 58 mm.
    pub dots: u32,
    /// Cash drawer pin: 0 (pin 2) or 1 (pin 5).
    pub drawer_pin: u8,
    /// Dots fed before cutting.
    pub feed_before_cut: u8,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Deserialize)]
#[serde(rename_all = "lowercase")]
pub enum PrinterKind {
    Network,
    Device,
    File,
    None,
}

#[derive(Debug, Clone, Deserialize)]
pub struct ScaleConfig {
    pub port: String,
    #[serde(default = "default_baud")]
    pub baud: u32,
    /// Bytes sent to ask for a weight (many scales want "W" or ENQ). Empty: the scale streams.
    #[serde(default)]
    pub request: String,
}

fn default_baud() -> u32 {
    9600
}

impl Default for Config {
    fn default() -> Self {
        Self {
            listen: "127.0.0.1:9100".into(),
            token: None,
            allowed_origins: vec!["*".into()],
            printer: PrinterConfig::default(),
            printers: BTreeMap::new(),
            scale: None,
        }
    }
}

impl Default for PrinterConfig {
    fn default() -> Self {
        Self {
            kind: PrinterKind::None,
            target: String::new(),
            dots: 576,
            drawer_pin: 0,
            feed_before_cut: 80,
        }
    }
}

impl Config {
    pub fn load(path: &Path) -> Result<Self, String> {
        match std::fs::read_to_string(path) {
            Ok(text) => Self::parse(&text),
            Err(e) if e.kind() == std::io::ErrorKind::NotFound => Ok(Self::default()),
            Err(e) => Err(format!("{}: {e}", path.display())),
        }
    }

    pub fn parse(text: &str) -> Result<Self, String> {
        toml::from_str(text).map_err(|e| e.to_string())
    }

    /// The receipt printer (no name) or a named one.
    pub fn printer_named(&self, name: Option<&str>) -> Option<&PrinterConfig> {
        match name.filter(|n| !n.is_empty() && *n != "receipt") {
            None => Some(&self.printer),
            Some(n) => self.printers.get(n),
        }
    }

    pub fn origin_allowed(&self, origin: &str) -> bool {
        self.allowed_origins
            .iter()
            .any(|o| o == "*" || o.eq_ignore_ascii_case(origin))
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn reads_a_full_file() {
        let c = Config::parse(
            r#"
            listen = "127.0.0.1:9200"
            token = "secret"
            allowed_origins = ["https://pos.shop.iq"]
            [printer]
            kind = "network"
            target = "192.168.1.50:9100"
            dots = 384
            [scale]
            port = "COM4"
            "#,
        )
        .unwrap();
        assert_eq!(c.listen, "127.0.0.1:9200");
        assert_eq!(c.printer.kind, PrinterKind::Network);
        assert_eq!(c.printer.dots, 384);
        assert_eq!(c.scale.as_ref().unwrap().baud, 9600);
        assert!(c.origin_allowed("https://POS.shop.iq"));
        assert!(!c.origin_allowed("https://evil.example"));
    }

    #[test]
    fn named_printers() {
        let c = Config::parse(
            r#"
            [printer]
            kind = "file"
            target = "receipt.bin"
            [printers.grill]
            kind = "network"
            target = "192.168.1.60:9100"
            dots = 384
            "#,
        )
        .unwrap();
        assert_eq!(c.printer_named(None).unwrap().target, "receipt.bin");
        assert_eq!(c.printer_named(Some("grill")).unwrap().dots, 384);
        assert_eq!(c.printer_named(Some("grill")).unwrap().drawer_pin, 0);
        assert!(c.printer_named(Some("bar")).is_none());
    }

    #[test]
    fn defaults_when_empty() {
        let c = Config::parse("").unwrap();
        assert_eq!(c.printer.kind, PrinterKind::None);
        assert!(c.origin_allowed("http://anything"));
    }
}
