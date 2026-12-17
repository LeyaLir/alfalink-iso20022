# Руководство по установке PHPCades на сервер

- Установить пакеты:

    libboost-dev. php-dev, libxml2-dev, build-esseintial

        sudo apt-get install libboost-dev php-dev libxml2-dev build-essential

- Скачать архив с [КриптоПро CSP 5.0](https://www.cryptopro.ru/sites/default/files/private/csp/50/11455/linux-amd64_deb.tgz)

    распаковать этот архив:

        tar xvf linux-amd64_deb.tgz

- Установить минимальный набор пакетов КриптоПро CSP:
    
    установка

        cd linux-amd64_deb
        sudo ./install.sh

- Скачать архив с [КриптоПро ЭЦП SDK](https://www.cryptopro.ru/sites/default/files/products/cades/current_release_2_0/cades_linux_amd64.tar.gz), распаковать этот архив:
    
    распаковка
    
        tar xvf cades_linux_amd64.tar.gz

- Установить следующие пакеты:

    cprocsp-pki-2.0.1-cades, lsb-cprocsp-devel, cprocsp-pki-2.0.1-phpcades

        cd cades-linux-amd64
        sudo dpkg -i \
        cprocsp-pki-cades_2.0.0-1_amd64.deb \
        lsb-cprocsp-devel_5.0.11535-4_all.deb \
        cprocsp-pki-phpcades_2.0.0-1_amd64.deb

- В файле:

    /opt/cprocsp/src/phpcades/Makefile.unix

    Указать путь к директории с исходниками PHP в переменной PHPDIR.

        PHPDIR=/usr/include/php/20170718/

- Скопировать файл [патча для PHP 7](https://www.cryptopro.ru/sites/default/files/products/cades/php7_support.patch.zip) в директорию с исходниками расширения:

    копирование

        sudo cp ./php7_support.patch /opt/cprocsp/src/phpcades

- Установить g++-6 и сделать g++-6 версией для g++ по умолчанию:

    установка

        sudo apt-get install g++-6
        sudo update-alternatives --install /usr/bin/g++ g++ /usr/bin/g++-6 10
        sudo update-alternatives --install /usr/bin/g++ g++ /usr/bin/g++-7 10
        sudo update-alternatives --config g++

- Перейти в директорию с исходниками расширения:

    переход

        cd /opt/cprocsp/src/phpcades

- Выполнить команды:

    применение патча

        sudo -s
        patch -p0 < ./php7_support.patch
        eval `/opt/cprocsp/src/doxygen/CSP/../setenv.sh --64`;
        make -f Makefile.unix
        exit

- Вывести путь к расширениям PHP:

    просмотр путей

        php -i | grep extension_dir

- Создать в директории с расширениями символическую ссылку на собранную библиотеку libphpcades.so:

    создаем ссылку

        sudo ln -s /opt/cprocsp/src/phpcades/libphpcades.so $(php -i | awk '/extension_dir/ { print $3 }')

- В файле php.ini добавить расширение:

    extension=libphpcades.so

- Настройка завершена
