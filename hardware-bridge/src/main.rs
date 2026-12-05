use pos_bridge::{app, config::Config};
use std::path::PathBuf;

#[tokio::main]
async fn main() {
    tracing_subscriber::fmt()
        .with_env_filter(std::env::var("RUST_LOG").unwrap_or_else(|_| "info".into()))
        .init();

    let path = std::env::var_os("POS_BRIDGE_CONFIG")
        .map(PathBuf::from)
        .unwrap_or_else(|| {
            std::env::current_exe()
                .ok()
                .and_then(|p| p.parent().map(|d| d.join("bridge.toml")))
                .unwrap_or_else(|| "bridge.toml".into())
        });
    let config = match Config::load(&path) {
        Ok(c) => c,
        Err(e) => {
            eprintln!("bridge.toml: {e}");
            std::process::exit(2);
        }
    };

    let listener = match tokio::net::TcpListener::bind(&config.listen).await {
        Ok(l) => l,
        Err(e) => {
            eprintln!("cannot listen on {}: {e}", config.listen);
            std::process::exit(1);
        }
    };
    tracing::info!(
        "pos-bridge {} on http://{} (config {}), printer: {}",
        env!("CARGO_PKG_VERSION"),
        config.listen,
        path.display(),
        config.printer.kind_name()
    );

    axum::serve(listener, app(config))
        .with_graceful_shutdown(async {
            let _ = tokio::signal::ctrl_c().await;
        })
        .await
        .expect("server error");
}
