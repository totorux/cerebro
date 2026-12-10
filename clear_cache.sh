#!/bin/bash

##############################################################################
#                                                                            #
# Description	: Clear symfony cache                                        #
# OS			: Linux                                                      #
# Licence		: GPLv3                                                      #
# Version		: 0.0.1                                                      #
# Author		: Schneider Benoit <bschneider CHEZ maestria.fr>             #
#                                                                            #
##############################################################################

cd /var/www/cerebro
php bin/console cache:pool:clear cache.global_clearer
php bin/console cache:clear --no-warmup -e prod
chown -R www-data *
