{
  description = "Nextcloud Deck kanban board app";

  inputs = {
    omnixiah.url = "tarball+https://git.tatikoma.dev/omnixiah/omnixiah/archive/master.tar.gz";
  };

  outputs = { self, omnixiah }:
    let
      systems = [ "x86_64-linux" "aarch64-linux" ];
      forAllSystems = f:
        omnixiah.lib.genAttrs systems (system: f omnixiah.pkgs.${system});
    in
    {
      devShells = forAllSystems (pkgs:
        let
          php = pkgs.php.withExtensions ({ enabled, all }:
            enabled ++ (with all; [
              curl
              gd
              intl
              mbstring
              zip
              pdo_sqlite
              pdo_mysql
              pdo_pgsql
              sodium
              apcu
              xdebug
            ]));
        in
        {
          default = pkgs.mkShell {
            packages = [
              php
              php.packages.composer
              pkgs.nodejs
            ];
          };
        });
    };
}
