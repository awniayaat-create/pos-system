//! Sending bytes to the printer.

use crate::config::{PrinterConfig, PrinterKind};
use std::time::Duration;
use tokio::io::AsyncWriteExt;

pub async fn send(config: &PrinterConfig, bytes: &[u8]) -> Result<(), String> {
    match config.kind {
        PrinterKind::None => Err("no printer is set up in bridge.toml".into()),
        PrinterKind::Network => {
            let connect = tokio::net::TcpStream::connect(&config.target);
            let mut stream = tokio::time::timeout(Duration::from_secs(4), connect)
                .await
                .map_err(|_| format!("printer {} does not answer", config.target))?
                .map_err(|e| format!("printer {}: {e}", config.target))?;
            stream.write_all(bytes).await.map_err(|e| e.to_string())?;
            stream.flush().await.map_err(|e| e.to_string())?;
            Ok(())
        }
        PrinterKind::Device | PrinterKind::File => {
            let mut file = tokio::fs::OpenOptions::new()
                .write(true)
                .append(config.kind == PrinterKind::File)
                .create(config.kind == PrinterKind::File)
                .open(&config.target)
                .await
                .map_err(|e| format!("{}: {e}", config.target))?;
            file.write_all(bytes).await.map_err(|e| e.to_string())?;
            file.flush().await.map_err(|e| e.to_string())?;
            Ok(())
        }
    }
}
