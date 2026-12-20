
#Definicion de librerias y funciones
import os
import sqlite3

def cls():
    os.system("cls")

#Ver libro
def ver_libro():

    cls()
    conn = sqlite3.connect("moi_ebook123.db")
    print(" ")
    print("La Base de datos se ha abierto con exito.")
    
    try:

        for contador in range(1,26):

            a = """SELECT ID, LINE1, LINE2, LINE3, LINE4, LINE5, 
            LINE6,
            LINE7,
            LINE8,
            LINE9,
            LINE10,
            LINE11,
            LINE12,
            LINE13,
            LINE14,
            LINE15,
            LINE16,
            LINE17,
            LINE18,
            LINE19,
            LINE20,
            LINE21,
            LINE22,
            LINE23,
            LINE24,  
            LINE25,
            PAGENN
            from """            
            b = "TBL" + str(contador) + "_PAGINA" + str(contador)
            cursor = conn.execute(a+b)

            ###print(a+b)
            print(" ")
            print("Se ha realizado la sentencia SELECT "+ str(contador))

            for row in cursor:

                cls()
                print(" ")
                print("Esta es la Pagina " + str(contador))

                #print ("ID = ", row[0])
                print ("Linea1 = ", row[1])
                print ("Linea2 = ", row[2])
                print ("Linea3 = ", row[3])
                print ("Linea4 = ", row[4])
                print ("Linea5 = ", row[5])
                print ("Linea6 = ", row[6])
                print ("Linea7 = ", row[7])
                print ("Linea8 = ", row[8])
                print ("Linea9 = ", row[9])
                print ("Linea10 = ", row[10])
                print ("Linea11 = ", row[11])
                print ("Linea12 = ", row[12])
                print ("Linea13 = ", row[13])
                print ("Linea14 = ", row[14])
                print ("Linea15 = ", row[15])
                print ("Linea16 = ", row[16])
                print ("Linea17 = ", row[17])
                print ("Linea18 = ", row[18])
                print ("Linea19 = ", row[19])
                print ("Linea20 = ", row[20])
                print ("Linea21 = ", row[21])
                print ("Linea22 = ", row[22])
                print ("Linea23 = ", row[23])
                print ("Linea24 = ", row[24])
                print ("Linea25 = ", row[25])
                print ("Pagenn = ", row[26], "\n")

                entrada = input("Pulsa cualquier tecla para continuar...")

        print(" ")
        print("El libro se ha visto con exito.")

    except:

        print(" ")
        print("No se ha podido ver el libro.")

    conn.close()

#Modificar una linea de una pagina
def modificar():
    cls()
    conn = sqlite3.connect("moi_ebook123.db")
    print(" ")
    print("La Base de datos se ha abierto con exito.")

    try:
        ##preguntamos que numero de pagina queremos editar.
        plineyyy = input (" Que pagina deseas editar? <Pulsar 0 para salir> ")
        pyyy = int (plineyyy)

        print(" ")
        print ( " Vas a modificar la pagina numero " + plineyyy + ".")

        print(" ")
        press_enter = input (" Por favor pulsar < Enter>")

        #Acceder a la pagina de ayuda
        plineyyy2 = plineyyy
        if plineyyy == "999":
            plineyyy2 = "25"

        ###cambiar el filtro en la orden SELECT para mostrar pagenn = plineyyy
        a = "SELECT ID, LINE1,"
        b = " LINE2, LINE3, LINE4, LINE5, LINE6, LINE7, LINE8, LINE9, LINE10, LINE11, LINE12, LINE13, LINE14, LINE15, LINE16, LINE17, LINE18, LINE19, LINE20, LINE21, LINE22, LINE23, LINE24, LINE25, PAGENN from TBL" + plineyyy2 + "_PAGINA" + plineyyy2 + " where PAGENN = " + plineyyy
        cursor = conn.execute (a+b)

        print(" ")
        print ("Estas son las lineas de la pagina " + plineyyy)

        for row in cursor:
            
            #print ("ID = ", row[0])
            print ("Linea1 = ", row[1])
            print ("Linea2 = ", row[2])
            print ("Linea3 = ", row[3])
            print ("Linea4 = ", row[4])
            print ("Linea5 = ", row[5])
            print ("Linea6 = ", row[6])
            print ("Linea7 = ", row[7])
            print ("Linea8 = ", row[8])
            print ("Linea9 = ", row[9])
            print ("Linea10 = ", row[10])
            print ("Linea11 = ", row[11])
            print ("Linea12 = ", row[12])
            print ("Linea13 = ", row[13])
            print ("Linea14 = ", row[14])
            print ("Linea15 = ", row[15])
            print ("Linea16 = ", row[16])
            print ("Linea17 = ", row[17])
            print ("Linea18 = ", row[18])
            print ("Linea19 = ", row[19])
            print ("Linea20 = ", row[20])
            print ("Linea21 = ", row[21])
            print ("Linea22 = ", row[22])
            print ("Linea23 = ", row[23])
            print ("Linea24 = ", row[24])
            print ("Linea25 = ", row[25])
            print ("Pagenn = ", row[26], "\n")


        lineyyy = input (" Que linea deseas editar?...")
        yyy = int (lineyyy)

        print(" ")
        newline = input (" --> Escribe la linea nueva para sustituirla...")
        newline1 = newline.strip()
        ##strip remueve espacios sobrantes en la cadena

        if newline1 != "":
            #si el usuario no entra un string vacio, se ejecuta la orden UPDATE
            a = "UPDATE TBL" + plineyyy2 + "_PAGINA" + plineyyy2 + " set LINE" + lineyyy + " = "
            b = "'" + newline1 + "'" + " where PAGENN = " + plineyyy + " "
            c = a + b
            d = c.strip()
            print(d) ### d es un string con la orden SQLITE correcta
            conn. execute(d)
            conn.commit()

            print(" ")
            print(" Se ha modificado correctamente la pagina " + plineyyy)

    except:

        print (" ")
        print(" La base de datos no ha sido modificada.")
    
    conn.close()

#Creacion del menu principal

def mostrar_menu(nombre, opciones):  # incorporamos el parámetro para mostrar el nombre del menú
    print(f'# {nombre}. Seleccione una opción:')
    for clave in sorted(opciones):
        print(f' {clave}) {opciones[clave][0]}')



def leer_opcion(opciones):
    print(" ")
    while (a := input('Opcion: ')) not in opciones:
        print('Opcion incorrecta, vuelva a intentarlo.')
    return a


def ejecutar_opcion(opcion, opciones):
    opciones[opcion][1]()


def generar_menu(nombre, opciones, opcion_salida):  # incorporamos el parámetro para mostrar el nombre del menú
    opcion = None
    while opcion != opcion_salida:
        mostrar_menu(nombre, opciones)
        opcion = leer_opcion(opciones)
        ejecutar_opcion(opcion, opciones)
        print()

def menu_principal():
    cls()
    opciones = {
        '1': ('Ver Libro', ver_libro),
        '2': ('Modificar', modificar),
        '3': ('Salir', salir)
    }

    generar_menu('Menu Principal', opciones, '3')


def salir():
    print(" ")
    print("Saliendo...Adios --> ;)")


if __name__ == '__main__':
    menu_principal()

#Fin del codigo